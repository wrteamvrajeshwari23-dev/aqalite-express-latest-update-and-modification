<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Version 4.0.5.
 *
 * Steps (add each change as a numbered step here and as a private method below, called from up()):
 *
 *  1. SMS gateways (see smsGateways()): `sms_gateway` setting (Twilio, MSG91, Fast2SMS, 2Factor; '' = off), set to
 *     "twilio" on installs whose Twilio switch (`twilio_method`) was on, so SMS keeps going out after the upgrade;
 *     sms_templates.gateway_template_ids (JSON, per-gateway DLT / Flow template id); and the "customer_otp" template
 *     ([OTP] is your verification code from [Store Name]) used for phone verification codes.
 *  2. Chat (see chat()): chat_conversations (support: admin with a customer / seller / delivery boy; order: customer,
 *     seller and delivery boy of one order) and chat_messages; permissions chat_list and chat_settings (admin panel,
 *     category "chat", granted to the Super Admin and Admin roles) and seller_chat (seller users, granted to the Seller role); chat settings with their
 *     defaults (inserted only when missing).
 *  3. Invoice numbering (see invoiceNumbering()): invoice_numbers (one stored number per document: doc_type invoice |
 *     return, seller_id 0 = admin, ref_id = order id / POS return id, period + sequence for the counter) and the admin
 *     settings invoice_numbering_enabled / return_numbering_enabled written as 0: numbering stays OFF until it is switched
 *     on in Invoice & Receipt Settings (sellers inherit the admin values until they save their own).
 *  4. AI providers (see aiProviders()).
 *  5. Seller page builder (see sellerPages()): seller_pages (a seller's own Page Builder pages: draft / published
 *     section trees, header settings, one default store page per seller), permissions seller_page_builder_list /
 *     _create / _update / _delete (category seller_panel, granted to the Seller role) and a published default page for
 *     every seller that has none: app bar (app, tablet) or site header (web) + a grid of the seller's products.
 *     New sellers get the same page when they are created (Seller model). Scheduling like the Home Builder:
 *     scheduled_publish_at (publish the draft at a time), starts_at / ends_at (live window: the page is the store
 *     page while open) and fallback_page_id (page that takes over when it closes; else the default store page).
 *  6. Add-ons and Shiprocket (see addonsAndShipping()): plugins (installed add-ons: version, on/off, encrypted purchase
 *     code, Validator licence state and when it was last checked), shipping_configurations (a courier add-on's settings:
 *     seller_id 0 = the admin's account, else a seller's own account; secrets encrypted), seller_pickup_addresses (the
 *     address a courier collects a seller's parcels from), courier columns on order_items (provider, account, Shiprocket
 *     order / shipment id, waybill, courier, label, tracking link, last courier status), the `shiprocket_mode` setting
 *     (disabled | admin | seller; inserted as disabled) and the permission manage_plugins (category system, granted to
 *     the Super Admin and Admin roles).
 *  9. Customer business details (see businessDetails()): user_business_details (legal company name + tax ID per
 *     customer), orders.business_legal_name / business_tax_id (copy for the invoice), three invoice settings.
 * 10. AI (see aiSellerAccess()): ai_usage_logs.seller_id, setting ai_seller_access, chat_conversations.ai_tags /
 *     ai_issue / ai_tagged_at.
 * 11. Promo code cashback (see promoCashback()): promo_codes.benefit_type (discount | cashback), orders.cashback_amount /
 *     cashback_status / cashback_credited_at / cashback_redeemed_early, and the cashback_credited / cashback_redeemed
 *     notification, SMS and e-mail templates.
 * 12. Spin the wheel and scratch cards (see rewards()): spin_wheel_campaigns (home-page game per module, with its
 *     design), spin_wheel_segments, reward_spins (one row per spin), scratch_card_rewards, scratch_cards, setting
 *     scratch_cards (off), permission manage_rewards, templates spin_wheel_won / scratch_card_earned.
 * 13. Product videos and reels (see videosAndReels()): product_videos, reels, reel_products, reel_likes, reel_saves, reel_views,
 *     reel_reports, settings product_video / reels (per module, off), permission manage_reels, seller templates
 *     reel_disabled / reel_deleted (notification, SMS, e-mail). product_videos.product_variant_id: videos of one variant
 *     (variant-wise images), 0 = a video of the whole product.
 *  7. Cart reminder templates (see cartReminderTemplates()): one notification template `cart_reminder` for every cart
 *     reminder (the automatic first and later reminders and "Send reminder" on the Abandoned Carts pages). The old
 *     `cart_reminder_first` row becomes `cart_reminder` (its text, edits and translations are kept); the
 *     `cart_reminder_interval` row and its translations are removed. Adds the SMS template `cart_reminder` when missing.
 * 14. POS customer owner (see posCustomerOwner()): nullable pos_users.seller_id, the store that registered the till
 *     customer, so a seller's POS lists only its own. Existing customers go to the store of their first bill; one
 *     without a bill has no known owner and stays NULL. The column is added only when missing, and only customers
 *     without an owner are filled.
 * 15. Activity logs (see activityLogs()): activity_logs, one row per successful create / edit / delete made in the
 *     admin panel (panel "admin") or in a seller panel (panel "seller", with seller_id = the store, by the owner or one
 *     of its staff logins): who (login id, name, e-mail, role), when, what (module, action, record, changed fields,
 *     masked request fields), IP and browser. Setting activity_log_retention_days (90): older rows are deleted daily.
 * 16. Zone Super Admins (see zoneAdmins()): nullable admins.zone_ids (JSON list of city ids). A Super Admin with zones
 *     sees only the sellers, delivery boys, orders and zones (cities) of those zones; NULL = every zone (the main one).
 * 17. Seller-wise invoices (see sellerWiseInvoice()): order_seller_invoices (one row per seller of a multi-seller order
 *     placed while the setting is on: sequence for "<invoice no>-N" and the seller's share at checkout) and the setting
 *     seller_wise_invoice = 0 (off: orders and invoices stay as they are).
 * 18. Panel usability (see panelUsability()): admin_preferences (one JSON value per login and key: list columns and
 *     filters, saved views, dashboard layout), order_staff_notes (internal notes on an order: panel admin = admin staff
 *     only, panel seller = that store only; never shown to customers), scheduled_reports (a report e-mailed daily or
 *     weekly to an address, by an admin login or a seller) and product_variants.low_stock_limit (own limit, NULL = the
 *     store-wide low_stock_limit) + low_stock_notified_at (so a low-stock alert is sent once until stock goes back up),
 *     and an activity_logs (module, record_id) index for the order history card.
 * 19. Reward chances in % (see rewardChances()): spin wheel segments and scratch card rewards keep their `weight`
 *     column, now in hundredths of a percent (100 % = 10000) so the admin panel enters chances out of 100 %. Existing
 *     weights are rescaled with the same odds (App\Support\RewardChances). Data only; the APIs do not change.
 * 20. Notification settings (see notificationChannels()): notification_channel_settings, one row per event + audience
 *     with mail / sms / push switches. No row = everything on, so nothing changes until an admin turns a channel off.
 * 21. Support number in international form (see supportNumberPlus()): "6359302924" with country code +91 becomes
 *     "+916359302924"; the setting keeps its name, the APIs return the number with its "+". Runs once per value.
 * 22. System Updater permission (see systemUpdaterPermission()): manage_system_updater is in PermissionSeeder but was
 *     never created on upgraded installs, so Settings > System Updater sent even the Super Admin to the dashboard.
 *     Created (same category as manage_system_registration) and given to the Super Admin role, as the seeder does.
 * 24. Unused static files (see removeUnusedAssets()): files in public/ that nothing loads any more (no reference in the
 *     code, the build or the database; unchanged since 3 Nov 2026) are deleted from upgraded installs, because an
 *     update only adds and replaces files. Bootstrap Icons single SVGs (the panel uses the icon font), unused icons,
 *     old dashboard / section style images, Iconly broken + bulk, Font Awesome .ttf copies, installer leftovers.
 *     Files only: missing ones are skipped, folders left empty are removed. down() cannot bring them back.
 *
 * 25. Seller switches itself off: `sellers.self_deactivated` marks a deactivation made by the seller from the profile menu
 *     switch, so only that one can be switched back on by the seller (an admin's deactivation stays with the admin).
 *
 * Rules for every step, so the migration is safe on fresh installs, on upgrades from any older version and when it is
 * run again after new steps were added (installs that already ran it get the new steps through "Update database"):
 *  - Guard schema changes: Schema::hasTable / hasColumn / hasIndex before creating, and check the columns of existing
 *    indexes, not only their name, so no duplicate index is created.
 *  - Data changes use insertOrIgnore / updateOrInsert or check for the row first; never overwrite what the admin saved.
 *  - No file deletion without checking the file is no longer referenced.
 *  - down() reverses only what up() added (new tables, columns, indexes, settings), never existing data.
 */
return new class extends Migration
{
    /** Chat settings and their defaults (Settings > Chat). */
    private const CHAT_SETTINGS = [
        'chat_enabled' => '1',                    // master switch
        'chat_customer_seller' => '1',            // customer <-> seller order chat
        'chat_customer_delivery_boy' => '1',      // customer <-> delivery boy order chat
        'chat_seller_delivery_boy' => '1',        // seller <-> delivery boy pickup chat
        'chat_order_days_after_delivery' => '7',  // order chats become read-only this many days after delivery
        'chat_attachments' => '1',                // images in messages
        'chat_ai_enabled' => '1',                 // AI reply suggestions for agents (needs the Gemini key, text_gen_key)
        // Email / mobile of the other side in chat, per viewer: full | masked | hidden (Settings > Chat > Contact details).
        'chat_contact_visibility' => '{"admin":{"email":"full","mobile":"full"},"seller":{"email":"masked","mobile":"masked"},"delivery_boy":{"email":"hidden","mobile":"full"},"customer":{"email":"hidden","mobile":"masked"}}',
    ];

    private const SELLER_PAGE_PERMISSIONS = [
        'seller_page_builder_list', 'seller_page_builder_create', 'seller_page_builder_update', 'seller_page_builder_delete',
    ];

    public function up(): void
    {
        // 1. SMS gateways -------------------------------------------------------------------------------------------
        $this->smsGateways();

        // 2. Chat ----------------------------------------------------------------------------------------------------
        $this->chat();

        // 3. Invoice numbering (off) ---------------------------------------------------------------------------------
        $this->invoiceNumbering();

        // 4. AI providers (Settings > AI Settings) -------------------------------------------------------------------
        $this->aiProviders();

        // 5. Seller page builder + default store pages ----------------------------------------------------------------
        $this->sellerPages();

        // 6. Add-ons (Shiprocket) ------------------------------------------------------------------------------------------
        $this->addonsAndShipping();

        // 7. One cart reminder template (notification + SMS) ----------------------------------------------------------
        $this->cartReminderTemplates();

        // 8. Stock alerts: back in stock + price drop (table, settings, templates, permission) ----------------------
        $this->stockAlerts();

        // 9. Customer business details on invoices (table, order copy, settings) -------------------------------------
        $this->businessDetails();

        // 10. AI: seller access and limits, usage per seller, chat tags ------------------------------------------------
        $this->aiSellerAccess();

        // 11. Promo code cashback (benefit type, order cashback columns, templates) -------------------------------------
        $this->promoCashback();

        // 12. Spin the wheel + scratch cards ------------------------------------------------------------------------
        $this->rewards();

        // 13. Product videos + reels ----------------------------------------------------------------------------------
        $this->videosAndReels();

        // 14. POS customer owner (seller of a till customer) -----------------------------------------------------------
        $this->posCustomerOwner();

        // 15. Activity logs (who changed what in the admin and seller panels) ----------------------------------------
        $this->activityLogs();

        // 16. Zone Super Admins (Super Admins limited to some zones) ---------------------------------------------------
        $this->zoneAdmins();

        // 17. Seller-wise invoices (one invoice per seller of a multi-seller order) ---------------------------------------
        $this->sellerWiseInvoice();

        // 18. Panel usability (preferences, order staff notes, scheduled reports, per-variant low stock) ----------------
        $this->panelUsability();

        // 19. Reward chances in % (existing weights rescaled to 100 % = 10000, same odds) ---------------------------
        $this->rewardChances();

        // 20. Notification settings (mail / SMS / push per event and audience) -----------------------------------
        $this->notificationChannels();

        // 21. Support number with its country code and "+" ------------------------------------------------------
        $this->supportNumberPlus();

        // 22. System Updater permission for the Super Admin ----------------------------------------------------
        $this->systemUpdaterPermission();

        // 23. Scheduled reports: one recurrence model, run + per-recipient delivery records -------------------------
        $this->scheduledReportRecurrence();

        // 24. Unused static files (no longer referenced anywhere) ----------------------------------------------------
        $this->removeUnusedAssets();

        // 25. Seller switched itself off (only that one may switch itself back on) ---------------------------------
        $this->sellerSelfDeactivated();
    }

    private function sellerSelfDeactivated(): void
    {
        if (Schema::hasTable('sellers') && !Schema::hasColumn('sellers', 'self_deactivated')) {
            Schema::table('sellers', fn (Blueprint $t) => $t->boolean('self_deactivated')->default(false));
        }
    }

    /**
     * Step 24. Deletes static files nothing uses any more (checked against the code, public/build and the database).
     * Paths are relative to public/. Safe to re-run: missing files are skipped and a failed delete never stops the update.
     */
    private function removeUnusedAssets(): void
    {
        $public = realpath(public_path());
        if ($public === false) {
            return;
        }
        $files = [
            'assets/images/dashboard/Cancelled.svg',
            'assets/images/dashboard/Delivered.svg',
            'assets/images/dashboard/Out_For_Delivery.svg',
            'assets/images/dashboard/Payment_Pending.svg',
            'assets/images/dashboard/Processed.svg',
            'assets/images/dashboard/Received.svg',
            'assets/images/dashboard/Returned.svg',
            'assets/images/dashboard/Shipped.svg',
            'assets/images/dashboard/Total_Customers.svg',
            'assets/images/dashboard/Total_Orders.svg',
            'assets/vendors/bootstrap-icons/bootstrap-icons.json',
            'assets/vendors/bootstrap-icons/index.html',
            'assets/vendors/fontawesome/webfonts/fa-brands-400.ttf',
            'assets/vendors/fontawesome/webfonts/fa-regular-400.ttf',
            'assets/vendors/fontawesome/webfonts/fa-solid-900.ttf',
            'assets/vendors/fontawesome/webfonts/fa-v4compatibility.ttf',
            'assets/vendors/iconly/broken.css',
            'assets/vendors/iconly/bulk.css',
            'assets/vendors/iconly/fonts/Iconly-Broken.eot',
            'assets/vendors/iconly/fonts/Iconly-Broken.svg',
            'assets/vendors/iconly/fonts/Iconly-Broken.ttf',
            'assets/vendors/iconly/fonts/Iconly-Broken.woff',
            'assets/vendors/iconly/fonts/Iconly-bulk.eot',
            'assets/vendors/iconly/fonts/Iconly-bulk.svg',
            'assets/vendors/iconly/fonts/Iconly-bulk.ttf',
            'assets/vendors/iconly/fonts/Iconly-bulk.woff',
            'assets/vendors/iconly/fonts/Iconly-light.eot',
            'fonts/vendor/font-awesome/fontawesome-webfont.eot',
            'fonts/vendor/font-awesome/fontawesome-webfont.svg',
            'fonts/vendor/font-awesome/fontawesome-webfont.ttf',
            'fonts/vendor/font-awesome/fontawesome-webfont.woff',
            'fonts/vendor/font-awesome/fontawesome-webfont.woff2',
            'images/app_style/App_Style_1.jpg',
            'images/app_style/App_Style_2.jpg',
            'images/app_style/App_Style_3.jpg',
            'images/app_style/App_Style_4.jpg',
            'images/error-403.png',
            'images/icons/Active users.svg',
            'images/icons/Bell.svg',
            'images/icons/Button.svg',
            'images/icons/CalendarDots.svg',
            'images/icons/Delivered Orders.svg',
            'images/icons/Pending Orders.svg',
            'images/icons/SquareSplitHorizontal.svg',
            'images/icons/Theme Switch.svg',
            'images/icons/Top_headeer_icons.svg',
            'images/icons/Type=Hover (2).svg',
            'images/icons/hide_password (1).svg',
            'images/icons/n_rev.svg',
            'images/icons/plusicon.svg',
            'images/icons/star hover.svg',
            'images/icons/total od.svg',
            'images/icons/total ret.svg',
            'images/icons/total revenu.svg',
            'images/icons/total revenue.svg',
            'images/web_style/Web_Style_1.jpg',
            'images/web_style/Web_Style_2.jpg',
            'images/web_style/Web_Style_3.jpg',
            'images/web_style/Web_Style_4.jpg',
            'installer/css/sass/_variables.sass',
            'installer/css/sass/style.sass',
            'installer/css/style.css',
            'installer/css/style.css.map',
            'installer/fonts/ionicons.eot',
            'installer/fonts/ionicons.svg',
            'installer/fonts/ionicons.ttf',
            'installer/fonts/ionicons.woff',
            'installer/img/pattern.png',
        ];
        // Bootstrap Icons: the single SVG files of the icon set (the panel uses bootstrap-icons.css + fonts/, which stay).
        $files = array_merge($files, array_map(
            fn ($p) => substr($p, strlen($public) + 1),
            glob($public . '/assets/vendors/bootstrap-icons/*.svg') ?: []
        ));
        $folders = [];
        foreach ($files as $relative) {
            $path = $public . '/' . $relative;
            $real = realpath($path);
            // only plain files inside public/ (no links or paths that lead elsewhere)
            if ($real === false || !str_starts_with($real, $public . DIRECTORY_SEPARATOR) || !is_file($real) || is_link($path)) {
                continue;
            }
            @unlink($real);
            $folders[dirname($real)] = true;
        }
        // Remove folders the deletes left empty (never public/ itself)
        foreach (array_keys($folders) as $dir) {
            while ($dir !== $public && str_starts_with($dir, $public . DIRECTORY_SEPARATOR) && is_dir($dir) && count(scandir($dir)) === 2) {
                @rmdir($dir);
                $dir = dirname($dir);
            }
        }
    }

    /**
     * Scheduled reports move from one report daily / weekly to several reports (`reports`, one e-mail) sent "every N hour | day | week | month | year" (App\Support\
     * ReportRecurrence), several recipients, an optional end date and next_run_at for the per-minute scheduler.
     * Runs (unique schedule + time: a send is created once) and deliveries (one row per recipient, retried alone).
     * Existing schedules keep their cadence: daily -> every 1 day, weekly -> every 1 week on the weekday they were
     * created, both at 09:00. Times in activated_at / next_run_at / scheduled_at are UTC.
     */
    private function scheduledReportRecurrence(): void
    {
        if (!Schema::hasTable('scheduled_reports')) {
            return;
        }
        $add = [
            'reports' => fn (Blueprint $t) => $t->string('reports', 255)->nullable()->after('report'), // JSON: several reports in one e-mail
            'recipient_emails' => fn (Blueprint $t) => $t->text('recipient_emails')->nullable()->after('email'),
            'repeat_interval' => fn (Blueprint $t) => $t->unsignedSmallInteger('repeat_interval')->default(1)->after('recipient_emails'),
            'repeat_unit' => fn (Blueprint $t) => $t->string('repeat_unit', 10)->default('day')->after('repeat_interval'),
            'repeat_on' => fn (Blueprint $t) => $t->string('repeat_on', 200)->nullable()->after('repeat_unit'),
            'repeat_months' => fn (Blueprint $t) => $t->string('repeat_months', 60)->nullable()->after('repeat_on'), // year: months 1-12
            'send_time' => fn (Blueprint $t) => $t->string('send_time', 5)->default('09:00')->after('repeat_on'),
            'end_date' => fn (Blueprint $t) => $t->date('end_date')->nullable()->after('send_time'),
            'activated_at' => fn (Blueprint $t) => $t->timestamp('activated_at')->nullable()->after('end_date'),
            'next_run_at' => fn (Blueprint $t) => $t->timestamp('next_run_at')->nullable()->after('activated_at'),
        ];
        foreach ($add as $column => $definition) {
            if (!Schema::hasColumn('scheduled_reports', $column)) {
                Schema::table('scheduled_reports', $definition);
            }
        }
        if (!Schema::hasIndex('scheduled_reports', ['is_active', 'next_run_at'])) {
            Schema::table('scheduled_reports', fn (Blueprint $t) => $t->index(['is_active', 'next_run_at']));
        }

        if (!Schema::hasTable('scheduled_report_runs')) {
            Schema::create('scheduled_report_runs', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('schedule_id');
                $table->timestamp('scheduled_at');                           // UTC: the occurrence this run sends
                $table->date('period_start')->nullable();                    // report period (application-local dates)
                $table->date('period_end')->nullable();
                $table->string('status', 10)->default('pending');            // pending | sending | sent | partial | failed | skipped
                $table->unsignedTinyInteger('attempts')->default(0);
                $table->timestamp('next_attempt_at')->nullable();            // UTC: retry of failed recipients
                $table->string('error', 500)->nullable();
                $table->timestamps();
                $table->unique(['schedule_id', 'scheduled_at']);
                $table->index(['status', 'next_attempt_at']);
            });
        }
        if (!Schema::hasTable('scheduled_report_deliveries')) {
            Schema::create('scheduled_report_deliveries', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('run_id');
                $table->string('email', 191);
                $table->string('status', 10)->default('pending');            // pending | sent | failed
                $table->unsignedTinyInteger('attempts')->default(0);
                $table->string('error', 500)->nullable();
                $table->timestamp('sent_at')->nullable();
                $table->timestamps();
                $table->unique(['run_id', 'email']);
            });
        }

        // Existing schedules: same cadence in the new model, next send computed from now.
        $weekdays = \App\Support\ReportRecurrence::WEEKDAYS;
        DB::table('scheduled_reports')->whereNull('recipient_emails')->orderBy('id')->get()->each(function ($row) use ($weekdays) {
            $weekly = $row->frequency === 'weekly';
            $created = $row->created_at ? \Carbon\Carbon::parse($row->created_at) : now();
            $values = [
                'reports' => json_encode([(string) $row->report]),
                'recipient_emails' => json_encode([strtolower(trim((string) $row->email))]),
                'repeat_interval' => 1,
                'repeat_unit' => $weekly ? 'week' : 'day',
                'repeat_on' => json_encode($weekly ? [$weekdays[$created->dayOfWeekIso - 1]] : []),
                'send_time' => '09:00',
                'activated_at' => now()->utc(),
            ];
            $values['next_run_at'] = $row->is_active
                ? \App\Support\ReportRecurrence::next((object) $values, now()->utc())
                : null;
            DB::table('scheduled_reports')->where('id', $row->id)->update($values);
        });
    }

    private function systemUpdaterPermission(): void
    {
        if (!Schema::hasTable('permissions') || !Schema::hasTable('role_has_permissions')) {
            return;
        }
        $category = DB::table('permissions')->where('name', 'manage_system_registration')->value('category_id');
        if (!$category) {
            // Fresh install: migrations run before the seeders, so there is no permission category yet.
            // PermissionSeeder creates manage_system_updater (category system) right after.
            return;
        }
        $id = DB::table('permissions')->where('name', 'manage_system_updater')->where('guard_name', 'web')->value('id');
        if (!$id) {
            $row = ['name' => 'manage_system_updater', 'guard_name' => 'web', 'created_at' => now(), 'updated_at' => now()];
            if (Schema::hasColumn('permissions', 'category_id')) {
                $row['category_id'] = $category;
            }
            $id = DB::table('permissions')->insertGetId($row);
        }
        $role = DB::table('roles')->where('name', 'Super Admin')->value('id');
        if ($role && !DB::table('role_has_permissions')->where(['permission_id' => $id, 'role_id' => $role])->exists()) {
            DB::table('role_has_permissions')->insert(['permission_id' => $id, 'role_id' => $role]);
        }
        app()[\Spatie\Permission\PermissionRegistrar::class]->forgetCachedPermissions();
    }

    private function supportNumberPlus(): void
    {
        if (!Schema::hasTable('settings')) {
            return;
        }
        $value = DB::table('settings')->where('variable', 'support_number')->value('value');
        if ($value === null || trim((string) $value) === '' || str_starts_with(trim((string) $value), '+')) {
            return;
        }
        $code = (string) DB::table('settings')->where('variable', 'country_code')->value('value');
        DB::table('settings')->where('variable', 'support_number')
            ->update(['value' => \App\Support\PhoneNumber::international((string) $value, $code)]);
    }

    private function notificationChannels(): void
    {
        if (!Schema::hasTable('notification_channel_settings')) {
            Schema::create('notification_channel_settings', function (Blueprint $t) {
                $t->id();
                $t->string('event', 60);
                $t->string('audience', 20);
                $t->boolean('mail')->default(true);
                $t->boolean('sms')->default(true);
                $t->boolean('push')->default(true);
                $t->timestamps();
                $t->unique(['event', 'audience']);
            });
        }
    }

    private function rewardChances(): void
    {
        if (Schema::hasTable('spin_wheel_segments') && Schema::hasTable('spin_wheel_campaigns')) {
            foreach (DB::table('spin_wheel_campaigns')->pluck('id') as $id) {
                \App\Support\RewardChances::normalizeSpinCampaign((int) $id);
            }
        }
        if (Schema::hasTable('scratch_card_rewards')) {
            foreach (DB::table('scratch_card_rewards')->distinct()->pluck('module_id') as $moduleId) {
                \App\Support\RewardChances::normalizeScratch((int) $moduleId);
            }
        }
    }

    private function permission(string $name, string $category, string $grantLike): void
    {
        if (!Schema::hasTable('permissions') || !Schema::hasTable('permission_categories')) {
            return;
        }
        $categoryId = DB::table('permission_categories')->where('name', $category)->value('id')
            ?: DB::table('permission_categories')->insertGetId(['name' => $category, 'guard_name' => 'web', 'created_at' => now(), 'updated_at' => now()]);
        $permissionId = DB::table('permissions')->where('name', $name)->value('id')
            ?: DB::table('permissions')->insertGetId(['name' => $name, 'guard_name' => 'web', 'category_id' => $categoryId, 'created_at' => now(), 'updated_at' => now()]);
        if (Schema::hasTable('role_has_permissions')) {
            $like = DB::table('permissions')->where('name', $grantLike)->value('id');
            foreach ($like ? DB::table('role_has_permissions')->where('permission_id', $like)->pluck('role_id') : [] as $roleId) {
                DB::table('role_has_permissions')->insertOrIgnore(['permission_id' => $permissionId, 'role_id' => $roleId]);
            }
        }
    }

    private function setting(string $variable, array $value): void
    {
        if (Schema::hasTable('settings') && !DB::table('settings')->where('variable', $variable)->exists()) {
            DB::table('settings')->insert(['variable' => $variable, 'value' => json_encode($value)]);
        }
    }

    /** Scroll & Shop (was "Reels"): the seller templates of databases that already have the old default text get the new wording. */
    private function reelTemplateTexts(string $verb): array
    {
        return [
            'notification_templates' => [['Your reel was ' . $verb, 'Your Scroll & Shop video was ' . $verb], ['your reel "', 'your Scroll & Shop video "']],
            'sms_templates' => [['Reel ' . ucfirst($verb), 'Video ' . ucfirst($verb)], ['your reel "', 'your Scroll & Shop video "']],
            'email_templates' => [['Your reel "', 'Your Scroll & Shop video "'], ['Your reel <strong>', 'Your Scroll & Shop video <strong>']],
        ];
    }

    private function renameReelTexts(array $byType): void
    {
        foreach ($byType as $type => $tables) {
            foreach ($tables as $table => $pairs) {
                if (!Schema::hasTable($table)) {
                    continue;
                }
                foreach (DB::table($table)->where('type', $type)->get(['id', 'title', 'message']) as $row) {
                    $title = $row->title;
                    $message = $row->message;
                    foreach ($pairs as [$from, $to]) {
                        $title = str_replace($from, $to, (string) $title);
                        $message = str_replace($from, $to, (string) $message);
                    }
                    if ($title !== $row->title || $message !== $row->message) {
                        DB::table($table)->where('id', $row->id)->update(['title' => $title, 'message' => $message]);
                    }
                }
            }
        }
    }

    private function templates(array $templates, array $placeholders): void
    {
        foreach ($templates as $type => $t) {
            if (Schema::hasTable('notification_templates') && !DB::table('notification_templates')->where('type', $type)->exists()) {
                DB::table('notification_templates')->insert(['type' => $type, 'title' => $t['title'], 'message' => $t['message'],
                    'placeholders' => json_encode($placeholders), 'created_at' => now(), 'updated_at' => now()]);
            }
            if (isset($t['sms']) && Schema::hasTable('sms_templates') && !DB::table('sms_templates')->where('type', $type)->exists()) {
                DB::table('sms_templates')->insert(['type' => $type, 'title' => $t['sms_title'], 'message' => $t['sms'], 'created_at' => now(), 'updated_at' => now()]);
            }
            if (isset($t['email']) && Schema::hasTable('email_templates') && !DB::table('email_templates')->where('type', $type)->exists()) {
                DB::table('email_templates')->insert(['type' => $type, 'title' => $t['email_title'], 'message' => $t['email'], 'created_at' => now(), 'updated_at' => now()]);
            }
        }
    }

    /** Spin the wheel (spins earned on orders and/or one free spin a day) and scratch cards (wallet recharge, place order). */
    private function rewards(): void
    {
        if (!Schema::hasTable('spin_wheel_campaigns')) {
            Schema::create('spin_wheel_campaigns', function (Blueprint $t) {
                $t->id();
                $t->unsignedBigInteger('module_id')->default(1)->index();
                $t->string('name', 100);                             // admin name
                $t->string('title', 100);                            // shown to customers
                $t->string('subtitle', 200)->nullable();
                $t->string('button_text', 30)->default('SPIN');
                $t->text('terms')->nullable();
                $t->dateTime('start_at')->nullable();
                $t->dateTime('end_at')->nullable();
                $t->tinyInteger('is_active')->default(0);            // one active campaign per module
                $t->unsignedSmallInteger('spins_per_day')->default(1);
                $t->unsignedInteger('max_spins_per_user')->default(0);    // lifetime, 0 = no limit
                $t->unsignedInteger('min_delivered_orders')->default(0);  // 0 = every signed-in customer
                $t->decimal('daily_budget', 12, 2)->default(0);           // wallet prizes a day, 0 = no limit
                $t->string('code_prefix', 10)->default('SPIN');
                $t->json('theme')->nullable();                       // UI builder: colours, style, animation
                $t->json('placement')->nullable();                   // home popup / floating button / banner
                $t->timestamps();
            });
        }
        if (!Schema::hasTable('spin_wheel_segments')) {
            Schema::create('spin_wheel_segments', function (Blueprint $t) {
                $t->id();
                $t->unsignedBigInteger('module_id')->default(1)->index();
                $t->unsignedBigInteger('campaign_id')->nullable()->index();
                $t->string('label', 60);
                $t->string('reward_type', 20)->default('none');      // wallet | promo_code | none
                $t->string('value_type', 12)->default('amount');     // amount | percentage (promo codes)
                $t->decimal('value', 12, 2)->default(0);
                $t->decimal('max_amount', 12, 2)->default(0);        // promo percentage cap
                $t->decimal('min_order_amount', 12, 2)->default(0);  // promo code minimum order
                $t->unsignedSmallInteger('validity_days')->default(7);
                $t->unsignedInteger('weight')->default(1);           // chance relative to the other segments
                $t->unsignedInteger('winner_limit')->default(0);     // total wins allowed, 0 = no limit
                $t->string('color', 9)->default('#3b82f6');
                $t->tinyInteger('status')->default(1);
                $t->unsignedSmallInteger('sort')->default(0);
                $t->timestamps();
            });
        }
        if (!Schema::hasTable('reward_spins')) {
            Schema::create('reward_spins', function (Blueprint $t) {
                $t->id();
                $t->unsignedBigInteger('user_id');
                $t->unsignedBigInteger('campaign_id')->nullable()->index();
                $t->string('request_token', 64)->nullable();         // a retried spin request gets the same result
                $t->string('source', 12)->default('order');          // order | daily
                $t->unsignedBigInteger('order_id')->nullable();
                $t->string('status', 12)->default('available');      // locked | available | used | expired | void
                $t->timestamp('available_at')->nullable();
                $t->timestamp('expires_at')->nullable();
                $t->unsignedBigInteger('segment_id')->nullable();
                $t->string('label', 60)->nullable();
                $t->string('reward_type', 20)->nullable();
                $t->decimal('reward_value', 12, 2)->default(0);
                $t->unsignedBigInteger('promo_code_id')->nullable();
                $t->timestamp('used_at')->nullable();
                $t->timestamps();
                $t->index(['user_id', 'status']);
                $t->index('order_id');
                $t->unique(['user_id', 'request_token'], 'reward_spins_user_token_unique');
            });
        }
        if (!Schema::hasTable('scratch_card_rewards')) {
            Schema::create('scratch_card_rewards', function (Blueprint $t) {
                $t->id();
                $t->unsignedBigInteger('module_id')->default(1)->index();
                $t->string('title', 60);
                $t->string('trigger', 12)->default('both');          // recharge | order | both
                $t->string('reward_type', 20)->default('wallet');    // wallet | promo_code | none
                $t->string('value_type', 12)->default('amount');     // amount | percentage (of the recharge / order amount, or promo %)
                $t->decimal('value', 12, 2)->default(0);
                $t->decimal('max_amount', 12, 2)->default(0);
                $t->decimal('min_order_amount', 12, 2)->default(0);
                $t->unsignedSmallInteger('validity_days')->default(7);
                $t->unsignedInteger('weight')->default(1);
                $t->tinyInteger('status')->default(1);
                $t->timestamps();
            });
        }
        if (!Schema::hasTable('scratch_cards')) {
            Schema::create('scratch_cards', function (Blueprint $t) {
                $t->id();
                $t->unsignedBigInteger('user_id');
                $t->string('source', 12);                            // recharge | order
                $t->unsignedBigInteger('order_id')->nullable();
                $t->string('source_ref', 64)->nullable();            // recharge transaction id
                $t->decimal('source_amount', 12, 2)->default(0);
                $t->unsignedBigInteger('reward_id')->nullable();
                $t->string('title', 60)->nullable();
                $t->string('reward_type', 20)->default('none');
                $t->decimal('reward_value', 12, 2)->default(0);
                $t->unsignedBigInteger('promo_code_id')->nullable();
                $t->string('status', 12)->default('available');      // locked | available | scratched | expired | void
                $t->timestamp('available_at')->nullable();
                $t->timestamp('expires_at')->nullable();
                $t->timestamp('scratched_at')->nullable();
                $t->timestamps();
                $t->index(['user_id', 'status']);
                $t->index('order_id');
                $t->unique(['source', 'source_ref'], 'scratch_cards_source_ref_unique');
            });
        }
        // Columns added after the first 4.0.5 builds (databases that already ran this step get them here).
        $add = [
            'spin_wheel_segments' => ['module_id' => fn (Blueprint $t) => $t->unsignedBigInteger('module_id')->default(1)->after('id')->index(),
                'campaign_id' => fn (Blueprint $t) => $t->unsignedBigInteger('campaign_id')->nullable()->after('module_id')->index(),
                'winner_limit' => fn (Blueprint $t) => $t->unsignedInteger('winner_limit')->default(0)->after('weight')],
            'scratch_card_rewards' => ['module_id' => fn (Blueprint $t) => $t->unsignedBigInteger('module_id')->default(1)->after('id')->index()],
            'scratch_cards' => ['module_id' => fn (Blueprint $t) => $t->unsignedBigInteger('module_id')->default(1)->after('user_id')->index()],
            'reward_spins' => ['campaign_id' => fn (Blueprint $t) => $t->unsignedBigInteger('campaign_id')->nullable()->after('user_id')->index(),
                'request_token' => fn (Blueprint $t) => $t->string('request_token', 64)->nullable()->after('campaign_id')],
        ];
        foreach ($add as $tbl => $cols) {
            foreach ($cols as $col => $def) {
                if (!Schema::hasColumn($tbl, $col)) {
                    Schema::table($tbl, fn (Blueprint $t) => $def($t));
                }
            }
        }
        // Scratch cards are per module: an order's card belongs to its order's module (recharge cards stay on 1).
        DB::table('scratch_cards as s')->join('orders as o', 'o.id', '=', 's.order_id')->whereNotNull('o.module_id')
            ->whereColumn('s.module_id', '<>', 'o.module_id')->update(['s.module_id' => DB::raw('o.module_id')]);
        $indexes = collect(Schema::getIndexes('reward_spins'))->pluck('name')->all();
        if (in_array('reward_spins_user_source_order_unique', $indexes, true)) {
            Schema::table('reward_spins', fn (Blueprint $t) => $t->dropUnique('reward_spins_user_source_order_unique'));
        }
        if (!in_array('reward_spins_user_token_unique', $indexes, true)) {
            Schema::table('reward_spins', fn (Blueprint $t) => $t->unique(['user_id', 'request_token'], 'reward_spins_user_token_unique'));
        }
        // The wheel is a home-page game now (campaigns), not an order reward: the old setting and template are not used.
        DB::table('settings')->where('variable', 'spin_wheel')->delete();
        DB::table('spin_wheel_segments')->whereNull('campaign_id')->delete();   // segments of the old order wheel
        if (Schema::hasTable('notification_templates')) {
            $old = DB::table('notification_templates')->where('type', 'spin_wheel_earned')->pluck('id');
            if ($old->isNotEmpty() && Schema::hasTable('notification_template_translations')) {
                DB::table('notification_template_translations')->whereIn('notification_template_id', $old)->delete();
            }
            DB::table('notification_templates')->whereIn('id', $old)->delete();
        }
        $this->setting('scratch_cards', ['enabled' => 0, 'on_recharge' => 1, 'recharge_min_amount' => 100, 'on_order' => 1,
            'order_min_amount' => 0, 'payment' => 'both', 'unlock' => 'delivered', 'expiry_days' => 30, 'max_cards_per_day' => 3, 'daily_budget' => 0]);
        $this->permission('manage_rewards', 'promo_code', 'promo_code_create');
        $this->templates([
            'spin_wheel_won' => ['title' => 'You won on the wheel!', 'message' => 'Hi {{customer_name}}, your spin-the-wheel prize is waiting in your {{app_name}} account.'],
            'scratch_card_earned' => ['title' => 'You got a scratch card!', 'message' => 'Hi {{customer_name}}, scratch your new card in {{app_name}} to reveal your reward.'],
        ], ['customer_name', 'app_name']);
    }

    /** Videos in the product media slider, and module-wise seller reels with products, likes, views and reports. */
    private function videosAndReels(): void
    {
        if (!Schema::hasTable('product_videos')) {
            Schema::create('product_videos', function (Blueprint $t) {
                $t->id();
                $t->unsignedBigInteger('product_id');
                $t->unsignedBigInteger('product_variant_id')->default(0); // 0 = whole product
                $t->string('video', 512);                            // storage path (local or external disk)
                $t->string('thumbnail', 512)->nullable();
                $t->unsignedInteger('duration')->default(0);         // seconds
                $t->unsignedBigInteger('size')->default(0);          // bytes
                $t->string('mime', 60)->nullable();
                $t->unsignedSmallInteger('sort')->default(0);
                $t->timestamps();
                $t->index('product_id');
            });
        }
        if (!Schema::hasColumn('product_videos', 'product_variant_id')) {
            Schema::table('product_videos', fn (Blueprint $t) => $t->unsignedBigInteger('product_variant_id')->default(0)->after('product_id'));
        }
        if (!Schema::hasTable('reels')) {
            Schema::create('reels', function (Blueprint $t) {
                $t->id();
                $t->unsignedBigInteger('module_id')->default(0);
                $t->unsignedBigInteger('seller_id');
                $t->string('title', 150)->nullable();
                $t->text('description')->nullable();
                $t->string('video', 512);
                $t->string('thumbnail', 512)->nullable();
                $t->unsignedInteger('duration')->default(0);
                $t->unsignedBigInteger('size')->default(0);
                $t->string('aspect_ratio', 8)->default('9:16');
                $t->string('status', 12)->default('active');        // active | hidden (by seller) | disabled (by admin)
                $t->unsignedBigInteger('views_count')->default(0);
                $t->unsignedBigInteger('likes_count')->default(0);
                $t->unsignedInteger('reports_count')->default(0);
                $t->string('disabled_reason', 255)->nullable();
                $t->timestamps();
                $t->softDeletes();
                $t->index(['module_id', 'status']);
                $t->index('seller_id');
            });
        }
        if (!Schema::hasTable('reel_products')) {
            Schema::create('reel_products', function (Blueprint $t) {
                $t->id();
                $t->unsignedBigInteger('reel_id');
                $t->unsignedBigInteger('product_id');
                $t->unsignedSmallInteger('sort')->default(0);
                $t->unique(['reel_id', 'product_id']);
                $t->index('product_id');
            });
        }
        if (!Schema::hasTable('reel_likes')) {
            Schema::create('reel_likes', function (Blueprint $t) {
                $t->id();
                $t->unsignedBigInteger('reel_id');
                $t->unsignedBigInteger('user_id');
                $t->timestamp('created_at')->nullable();
                $t->unique(['reel_id', 'user_id']);
                $t->index('user_id');
            });
        }
        if (!Schema::hasTable('reel_saves')) {
            Schema::create('reel_saves', function (Blueprint $t) {
                $t->id();
                $t->unsignedBigInteger('reel_id');
                $t->unsignedBigInteger('user_id');
                $t->timestamp('created_at')->nullable();
                $t->unique(['reel_id', 'user_id']);
                $t->index('user_id');
            });
        }
        if (!Schema::hasTable('reel_views')) {
            Schema::create('reel_views', function (Blueprint $t) {
                $t->id();
                $t->unsignedBigInteger('reel_id');
                $t->string('viewer', 64);                            // user:<id> or a hash of the guest device / IP
                $t->date('day');
                $t->unique(['reel_id', 'viewer', 'day'], 'reel_views_once_a_day');
            });
        }
        if (!Schema::hasTable('reel_reports')) {
            Schema::create('reel_reports', function (Blueprint $t) {
                $t->id();
                $t->unsignedBigInteger('reel_id');
                $t->unsignedBigInteger('user_id');
                $t->string('reason', 40);
                $t->string('details', 500)->nullable();
                $t->string('status', 12)->default('pending');        // pending | rejected | actioned
                $t->string('action', 12)->nullable();                // disabled | deleted
                $t->string('admin_note', 500)->nullable();
                $t->unsignedBigInteger('handled_by')->nullable();
                $t->timestamp('handled_at')->nullable();
                $t->timestamps();
                $t->unique(['reel_id', 'user_id']);
                $t->index('status');
            });
        }
        $this->setting('product_video', ['enabled' => 0, 'max_size_mb' => 20, 'max_duration' => 60, 'max_videos' => 2, 'formats' => ['mp4', 'webm', 'mov']]);
        $this->setting('reels', ['modules' => []]);
        $this->permission('manage_reels', 'product', 'product_update');
        $sellerPlaceholders = ['seller_name', 'store_name', 'reel_title', 'reason', 'app_name'];
        $this->templates([
            'reel_disabled' => [
                'title' => 'Your Scroll & Shop video was disabled', 'message' => 'Hi {{seller_name}}, your Scroll & Shop video "{{reel_title}}" was disabled after a report: {{reason}}.',
                'sms_title' => 'Video Disabled', 'sms' => 'Dear [Seller Name], your Scroll & Shop video "[Reel Title]" on [Store Name] was disabled after a report: [Reason].',
                'email_title' => 'Your Scroll & Shop video "{{reel_title}}" was disabled',
                'email' => '<p>Hi {{seller_name}},</p><p>Your Scroll & Shop video <strong>{{reel_title}}</strong> was reviewed after a customer report and has been <strong>disabled</strong>. It is no longer shown to customers.</p><p>Reason: {{reason}}</p><p>If you think this is a mistake, please contact {{app_name}} support.</p>',
            ],
            'reel_deleted' => [
                'title' => 'Your Scroll & Shop video was removed', 'message' => 'Hi {{seller_name}}, your Scroll & Shop video "{{reel_title}}" was removed after a report: {{reason}}.',
                'sms_title' => 'Video Removed', 'sms' => 'Dear [Seller Name], your Scroll & Shop video "[Reel Title]" on [Store Name] was removed after a report: [Reason].',
                'email_title' => 'Your Scroll & Shop video "{{reel_title}}" was removed',
                'email' => '<p>Hi {{seller_name}},</p><p>Your Scroll & Shop video <strong>{{reel_title}}</strong> was reviewed after a customer report and has been <strong>removed</strong>.</p><p>Reason: {{reason}}</p><p>If you think this is a mistake, please contact {{app_name}} support.</p>',
            ],
        ], $sellerPlaceholders);
        $this->renameReelTexts(['reel_disabled' => $this->reelTemplateTexts('disabled'), 'reel_deleted' => $this->reelTemplateTexts('removed')]);
    }

    /** Cashback paid to the wallet after the return period (or at once when the customer gives up returns). */
    private function promoCashback(): void
    {
        if (Schema::hasTable('promo_codes') && !Schema::hasColumn('promo_codes', 'benefit_type')) {
            Schema::table('promo_codes', function (Blueprint $t) {
                $t->string('benefit_type', 10)->default('discount')->after('discount_type'); // discount | cashback
            });
        }
        if (Schema::hasTable('orders')) {
            Schema::table('orders', function (Blueprint $t) {
                if (!Schema::hasColumn('orders', 'cashback_amount')) {
                    $t->decimal('cashback_amount', 12, 2)->default(0)->after('promo_discount');
                }
                if (!Schema::hasColumn('orders', 'cashback_status')) {
                    // null (no cashback) | pending | credited | cancelled
                    $t->string('cashback_status', 12)->nullable()->after('cashback_amount');
                }
                if (!Schema::hasColumn('orders', 'cashback_credited_at')) {
                    $t->timestamp('cashback_credited_at')->nullable()->after('cashback_status');
                }
                if (!Schema::hasColumn('orders', 'cashback_redeemed_early')) {
                    // 1 = the customer took the cashback at once and gave up returns on this order
                    $t->tinyInteger('cashback_redeemed_early')->default(0)->after('cashback_credited_at');
                }
            });
            if (Schema::hasColumn('orders', 'cashback_status') && !collect(Schema::getIndexes('orders'))->contains(fn ($i) => $i['columns'] === ['cashback_status'])) {
                Schema::table('orders', fn (Blueprint $t) => $t->index('cashback_status', 'orders_cashback_status_idx'));
            }
        }

        $templates = [
            'cashback_credited' => [
                'title' => '{{currency}}{{amount}} cashback added to your wallet',
                'message' => 'Hi {{customer_name}}, the cashback of {{currency}}{{amount}} for order #{{order_id}} is now in your wallet. Use it on your next order at {{store_name}}.',
                'sms_title' => 'Cashback Credited',
                'sms' => 'Dear [Customer Name], [Amount] cashback for order #[Order ID] is now in your [Store Name] wallet. Use it on your next order!',
                'email_title' => 'Your {{currency}}{{amount}} cashback is in your wallet',
                'email' => '<p>Hi {{customer_name}},</p><p>Good news: the return period for order <strong>#{{order_id}}</strong> has ended, so your cashback of <strong>{{currency}}{{amount}}</strong> has been added to your wallet.</p><p>You can use it on your next order at {{store_name}}.</p><p>Thank you for shopping with us.</p>',
            ],
            'cashback_redeemed' => [
                'title' => '{{currency}}{{amount}} cashback redeemed',
                'message' => 'Hi {{customer_name}}, {{currency}}{{amount}} cashback for order #{{order_id}} is in your wallet. As agreed, items in this order can no longer be returned.',
                'sms_title' => 'Cashback Redeemed',
                'sms' => 'Dear [Customer Name], [Amount] cashback for order #[Order ID] is in your [Store Name] wallet. Items in this order can no longer be returned.',
                'email_title' => '{{currency}}{{amount}} cashback redeemed for order #{{order_id}}',
                'email' => '<p>Hi {{customer_name}},</p><p>You chose to take your cashback now: <strong>{{currency}}{{amount}}</strong> for order <strong>#{{order_id}}</strong> has been added to your wallet.</p><p>As shown before you confirmed, the items in this order can no longer be returned.</p><p>Thank you for shopping at {{store_name}}.</p>',
            ],
        ];
        $placeholders = json_encode(['customer_name', 'order_id', 'amount', 'currency', 'store_name', 'app_name']);
        foreach ($templates as $type => $t) {
            if (Schema::hasTable('notification_templates') && !DB::table('notification_templates')->where('type', $type)->exists()) {
                DB::table('notification_templates')->insert(['type' => $type, 'title' => $t['title'], 'message' => $t['message'],
                    'placeholders' => $placeholders, 'created_at' => now(), 'updated_at' => now()]);
            }
            if (Schema::hasTable('sms_templates') && !DB::table('sms_templates')->where('type', $type)->exists()) {
                DB::table('sms_templates')->insert(['type' => $type, 'title' => $t['sms_title'], 'message' => $t['sms'], 'created_at' => now(), 'updated_at' => now()]);
            }
            if (Schema::hasTable('email_templates') && !DB::table('email_templates')->where('type', $type)->exists()) {
                DB::table('email_templates')->insert(['type' => $type, 'title' => $t['email_title'], 'message' => $t['email'], 'created_at' => now(), 'updated_at' => now()]);
            }
        }
    }

    /**
     * ai_usage_logs.seller_id (a seller's staff share their seller's monthly token allowance), the
     * `ai_seller_access` setting (Settings > AI Settings > Seller AI access: everything allowed, no limits), and the
     * chat tag columns the "top complaints" report reads (chat_conversations.ai_tags / ai_issue / ai_tagged_at).
     */
    private function aiSellerAccess(): void
    {
        if (Schema::hasTable('ai_usage_logs') && !Schema::hasColumn('ai_usage_logs', 'seller_id')) {
            Schema::table('ai_usage_logs', function (Blueprint $table) {
                $table->unsignedBigInteger('seller_id')->nullable()->after('user_id');
                $table->index(['seller_id', 'created_at'], 'ai_usage_logs_seller_month_idx');
            });
        }
        if (Schema::hasTable('chat_conversations')) {
            Schema::table('chat_conversations', function (Blueprint $table) {
                if (!Schema::hasColumn('chat_conversations', 'ai_tags')) {
                    $table->string('ai_tags', 191)->nullable();
                }
                if (!Schema::hasColumn('chat_conversations', 'ai_issue')) {
                    $table->string('ai_issue', 191)->nullable();
                }
                if (!Schema::hasColumn('chat_conversations', 'ai_tagged_at')) {
                    $table->timestamp('ai_tagged_at')->nullable();
                }
            });
        }
        if (Schema::hasTable('settings') && !DB::table('settings')->where('variable', 'ai_seller_access')->exists()) {
            DB::table('settings')->insert(['variable' => 'ai_seller_access', 'value' => json_encode(\App\Services\Ai\SellerAiPolicy::defaults())]);
        }
    }

    /**
     * Invoice Settings > Customer business details (global, admin only; inserted only when missing).
     *   business_invoice_enabled  customers may add a legal company name and tax ID to their invoices
     *   business_tax_id_label     label of the customer's tax ID (GSTIN, VAT No., TRN, Tax ID ...)
     *   invoice_tax_column_label  heading of the invoice tax column and summary (Tax, GST, VAT ...)
     */
    private const BUSINESS_DETAIL_SETTINGS = [
        'business_invoice_enabled' => '0',
        'business_tax_id_label' => 'GSTIN',
        'invoice_tax_column_label' => 'Tax',
    ];

    /**
     * user_business_details: one row per customer (user_id unique) with the legal company name and tax ID they want on
     * invoices; use_by_default remembers the checkout switch. orders.business_legal_name / business_tax_id: the copy
     * taken when the order is placed. Invoices print only that copy, so later edits never change an old invoice.
     */
    private function businessDetails(): void
    {
        if (!Schema::hasTable('user_business_details')) {
            Schema::create('user_business_details', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('user_id');
                $table->string('legal_name', 191);
                $table->string('tax_id', 30);
                $table->boolean('use_by_default')->default(true);
                $table->timestamps();
                $table->unique('user_id', 'user_business_details_user_unique');
                $table->foreign('user_id', 'user_business_details_user_fk')->references('id')->on('users')->cascadeOnDelete();
            });
        }
        if (Schema::hasTable('orders')) {
            Schema::table('orders', function (Blueprint $table) {
                if (!Schema::hasColumn('orders', 'business_legal_name')) {
                    $table->string('business_legal_name', 191)->nullable();
                }
                if (!Schema::hasColumn('orders', 'business_tax_id')) {
                    $table->string('business_tax_id', 30)->nullable();
                }
            });
        }
        // POS bills: the till's own copy of company name + tax ID (only when the cashier switches "Company invoice" on).
        if (Schema::hasTable('pos_orders')) {
            Schema::table('pos_orders', function (Blueprint $table) {
                if (!Schema::hasColumn('pos_orders', 'business_legal_name')) {
                    $table->string('business_legal_name', 191)->nullable();
                }
                if (!Schema::hasColumn('pos_orders', 'business_tax_id')) {
                    $table->string('business_tax_id', 30)->nullable();
                }
            });
        }
        // Seller setting: "Company invoice" in POS settings (off until the seller switches it on).
        if (Schema::hasTable('sellers') && !Schema::hasColumn('sellers', 'pos_company_invoice')) {
            Schema::table('sellers', fn (Blueprint $t) => $t->tinyInteger('pos_company_invoice')->default(0));
        }
        if (Schema::hasTable('settings')) {
            foreach (self::BUSINESS_DETAIL_SETTINGS as $variable => $value) {
                if (!DB::table('settings')->where('variable', $variable)->exists()) {
                    DB::table('settings')->insert(['variable' => $variable, 'value' => $value]);
                }
            }
        }
    }

    /** Settings of Customers > Stock Alerts (inserted only when missing). */
    private const STOCK_ALERT_SETTINGS = [
        'stock_alerts_enabled' => '1',          // "Notify me" on out-of-stock items
        'price_drop_alerts_enabled' => '1',     // price drop alerts
        'price_drop_for_favorites' => '1',      // favourites get price drop alerts without asking
        'price_drop_min_percent' => '5',        // smallest drop that is announced
        'stock_alert_push' => '1',
        'stock_alert_sms' => '0',               // only when SMS is on (Settings > SMS)
        'stock_alert_mail' => '0',             // only when mail is set up
    ];

    private function stockAlerts(): void
    {
        if (!Schema::hasTable('product_stock_alerts')) {
            Schema::create('product_stock_alerts', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('user_id');
                $table->unsignedBigInteger('product_id');
                $table->unsignedBigInteger('product_variant_id');
                $table->unsignedBigInteger('seller_id')->default(0);
                $table->unsignedBigInteger('module_id')->default(0);
                $table->string('type', 20)->default('back_in_stock');   // back_in_stock | price_drop
                $table->string('source', 20)->default('request');        // request (customer asked) | favorite
                $table->tinyInteger('status')->default(1)->comment('1 waiting, 2 notified, 0 cancelled');
                $table->decimal('price_at_request', 12, 2)->nullable();   // price drop: the price to beat
                $table->decimal('notified_price', 12, 2)->nullable();
                $table->timestamp('notified_at')->nullable();
                $table->timestamps();
                $table->unique(['user_id', 'product_variant_id', 'type'], 'psa_user_variant_type_unique');
                $table->index(['product_variant_id', 'status', 'type'], 'psa_variant_status_type_index');
                $table->index(['status', 'type'], 'psa_status_type_index');
                $table->index('product_id');
                $table->index('seller_id');
            });
        }

        if (Schema::hasTable('settings')) {
            foreach (self::STOCK_ALERT_SETTINGS as $variable => $value) {
                if (!DB::table('settings')->where('variable', $variable)->exists()) {
                    DB::table('settings')->insert(['variable' => $variable, 'value' => $value]);
                }
            }
        }

        $templates = [
            'back_in_stock' => [
                'title' => '{{product_name}} is back in stock!',
                'message' => '{{product_name}} ({{variant_name}}) is available again at {{currency}}{{price}}. Order now before it sells out.',
                'placeholders' => ['customer_name', 'product_name', 'variant_name', 'price', 'currency', 'store_name', 'app_name'],
                'sms_title' => 'Back In Stock',
                'sms' => 'Dear [Customer Name], [Product Name] ([Variant]) is back in stock at [Price]. Order now at [Store Name]!',
            ],
            'price_drop' => [
                'title' => 'Price drop: {{product_name}}',
                'message' => '{{product_name}} ({{variant_name}}) is now {{currency}}{{price}}, down from {{currency}}{{old_price}}. Grab the deal!',
                'placeholders' => ['customer_name', 'product_name', 'variant_name', 'price', 'old_price', 'currency', 'store_name', 'app_name'],
                'sms_title' => 'Price Drop',
                'sms' => 'Dear [Customer Name], [Product Name] ([Variant]) is now [Price], down from [Old Price]. Buy now at [Store Name]!',
            ],
        ];
        foreach ($templates as $type => $t) {
            if (Schema::hasTable('notification_templates') && !DB::table('notification_templates')->where('type', $type)->exists()) {
                DB::table('notification_templates')->insert([
                    'type' => $type, 'title' => $t['title'], 'message' => $t['message'],
                    'placeholders' => json_encode($t['placeholders']), 'created_at' => now(), 'updated_at' => now(),
                ]);
            }
            if (Schema::hasTable('sms_templates') && !DB::table('sms_templates')->where('type', $type)->exists()) {
                DB::table('sms_templates')->insert(['type' => $type, 'title' => $t['sms_title'], 'message' => $t['sms'], 'created_at' => now(), 'updated_at' => now()]);
            }
        }

        // Permission manage_stock_alerts (customer category), for the roles that can manage wishlists
        if (Schema::hasTable('permissions') && Schema::hasTable('permission_categories')) {
            $categoryId = DB::table('permission_categories')->where('name', 'customer')->value('id')
                ?: DB::table('permission_categories')->insertGetId(['name' => 'customer', 'guard_name' => 'web', 'created_at' => now(), 'updated_at' => now()]);
            $permissionId = DB::table('permissions')->where('name', 'manage_stock_alerts')->value('id')
                ?: DB::table('permissions')->insertGetId(['name' => 'manage_stock_alerts', 'guard_name' => 'web', 'category_id' => $categoryId, 'created_at' => now(), 'updated_at' => now()]);
            if (Schema::hasTable('role_has_permissions')) {
                $wishlists = DB::table('permissions')->where('name', 'manage_wishlists')->value('id');
                $roles = $wishlists ? DB::table('role_has_permissions')->where('permission_id', $wishlists)->pluck('role_id') : collect();
                foreach ($roles as $roleId) {
                    DB::table('role_has_permissions')->insertOrIgnore(['permission_id' => $permissionId, 'role_id' => $roleId]);
                }
            }
        }
    }

    private function cartReminderTemplates(): void
    {
        $placeholders = json_encode(['customer_name', 'product_name', 'measurement', 'item_count', 'store_name', 'app_name']);
        if (Schema::hasTable('notification_templates')) {
            $hasTranslations = Schema::hasTable('notification_template_translations');
            $current = DB::table('notification_templates')->where('type', 'cart_reminder')->first();
            $first = DB::table('notification_templates')->where('type', 'cart_reminder_first')->first();
            if (!$current && $first) {
                DB::table('notification_templates')->where('id', $first->id)
                    ->update(['type' => 'cart_reminder', 'placeholders' => $placeholders, 'updated_at' => now()]);
            } elseif (!$current) {
                DB::table('notification_templates')->insert([
                    'type' => 'cart_reminder',
                    'title' => 'Hi {{customer_name}}, your cart is waiting for you!',
                    'message' => '{{product_name}} and your other items are still in your cart. Complete your order today!',
                    'placeholders' => $placeholders,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            } elseif ($first) {
                // already merged on an earlier run: drop the leftover
                if ($hasTranslations) {
                    DB::table('notification_template_translations')->where('notification_template_id', $first->id)->delete();
                }
                DB::table('notification_templates')->where('id', $first->id)->delete();
            }
            $later = DB::table('notification_templates')->where('type', 'cart_reminder_interval')->pluck('id');
            if ($later->isNotEmpty()) {
                if ($hasTranslations) {
                    DB::table('notification_template_translations')->whereIn('notification_template_id', $later)->delete();
                }
                DB::table('notification_templates')->whereIn('id', $later)->delete();
            }
        }
        if (Schema::hasTable('sms_templates') && !DB::table('sms_templates')->where('type', 'cart_reminder')->exists()) {
            DB::table('sms_templates')->insert([
                'type' => 'cart_reminder',
                'title' => 'Cart Reminder',
                'message' => 'Dear [Customer Name], [Product Name] and your other items ([Item Count]) are still in your cart. Complete your order at [Store Name] today!',
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }
    }

    private function posCustomerOwner(): void
    {
        if (!Schema::hasTable('pos_users')) {
            return;
        }
        if (!Schema::hasColumn('pos_users', 'seller_id')) {
            Schema::table('pos_users', function (Blueprint $table) {
                $table->unsignedBigInteger('seller_id')->nullable()->index()->after('id');
            });
        }
        if (Schema::hasTable('pos_orders')) {
            DB::statement('UPDATE pos_users SET seller_id = (SELECT o.store_id FROM pos_orders o
                WHERE o.pos_user_id = pos_users.id AND o.store_id IS NOT NULL ORDER BY o.id LIMIT 1)
                WHERE seller_id IS NULL');
        }
    }

    private function activityLogs(): void
    {
        if (!Schema::hasTable('activity_logs')) {
            Schema::create('activity_logs', function (Blueprint $table) {
                $table->id();
                $table->string('panel', 10)->default('admin');               // admin | seller
                $table->unsignedBigInteger('seller_id')->nullable();         // seller panel: the store
                $table->unsignedBigInteger('admin_id')->nullable();          // the login (admins.id)
                $table->string('user_name', 191)->nullable();                // copied: stays readable if the login is deleted
                $table->string('user_email', 191)->nullable();
                $table->string('role_name', 191)->nullable();
                $table->string('action', 10);                                // create | update | delete
                $table->string('module', 100);                               // first path segment(s), e.g. products, sellers
                $table->string('record_id', 64)->nullable();
                $table->string('record_label', 255)->nullable();             // e.g. "Product #45 · Organic apples"
                $table->string('method', 10);
                $table->string('path', 255);
                $table->json('changes')->nullable();                         // [{model, id, action, fields: {f: [old, new]}}]
                $table->json('request_data')->nullable();                    // submitted fields, secrets masked
                $table->string('ip', 45)->nullable();
                $table->string('user_agent', 255)->nullable();
                $table->timestamp('created_at')->nullable()->index();
                $table->index(['panel', 'seller_id', 'created_at']);
                $table->index(['admin_id', 'created_at']);
            });
        }
        if (Schema::hasTable('settings') && !DB::table('settings')->where('variable', 'activity_log_retention_days')->exists()) {
            DB::table('settings')->insert(['variable' => 'activity_log_retention_days', 'value' => '90']);
        }
    }

    private function panelUsability(): void
    {
        if (!Schema::hasTable('admin_preferences')) {
            Schema::create('admin_preferences', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('admin_id');                      // the login (admins.id)
                $table->string('key', 120);                                  // e.g. list:orders, views:orders, dashboard
                $table->json('value')->nullable();
                $table->timestamps();
                $table->unique(['admin_id', 'key']);
            });
        }
        if (!Schema::hasTable('order_staff_notes')) {
            Schema::create('order_staff_notes', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('order_id')->index();
                $table->string('panel', 10)->default('admin');               // admin | seller
                $table->unsignedBigInteger('seller_id')->nullable();         // seller panel: the store
                $table->unsignedBigInteger('admin_id')->nullable();          // author login
                $table->string('author_name', 191)->nullable();              // copied: stays readable if the login is deleted
                $table->text('note');
                $table->timestamps();
                $table->index(['order_id', 'panel', 'seller_id']);
            });
        }
        if (!Schema::hasTable('scheduled_reports')) {
            Schema::create('scheduled_reports', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('admin_id')->nullable();          // admin panel login that set it up
                $table->unsignedBigInteger('seller_id')->nullable();         // seller panel: the store
                $table->unsignedInteger('module_id')->nullable();            // admin: module open when saved (seller: own module)
                $table->string('report', 40);                                // sales | orders | commission | low_stock
                $table->string('frequency', 10);                             // daily | weekly
                $table->string('email', 191);
                $table->boolean('is_active')->default(true);
                $table->timestamp('last_sent_at')->nullable();
                $table->timestamps();
                $table->index(['is_active', 'frequency']);
            });
        } elseif (!Schema::hasColumn('scheduled_reports', 'module_id')) {
            Schema::table('scheduled_reports', fn (Blueprint $t) => $t->unsignedInteger('module_id')->nullable()->after('seller_id'));
        }
        // Order history card reads an order's activity-log rows by module + record id.
        if (Schema::hasTable('activity_logs') && !Schema::hasIndex('activity_logs', ['module', 'record_id'])) {
            Schema::table('activity_logs', fn (Blueprint $t) => $t->index(['module', 'record_id']));
        }
        if (Schema::hasTable('product_variants')) {
            if (!Schema::hasColumn('product_variants', 'low_stock_limit')) {
                Schema::table('product_variants', fn (Blueprint $t) => $t->unsignedInteger('low_stock_limit')->nullable());
            }
            if (!Schema::hasColumn('product_variants', 'low_stock_notified_at')) {
                Schema::table('product_variants', fn (Blueprint $t) => $t->timestamp('low_stock_notified_at')->nullable());
            }
        }
    }

    private function zoneAdmins(): void
    {
        if (Schema::hasTable('admins') && !Schema::hasColumn('admins', 'zone_ids')) {
            Schema::table('admins', function (Blueprint $table) {
                $table->json('zone_ids')->nullable()->after('role_id');
            });
        }
    }

    public function down(): void
    {
        // 25. Seller switched itself off
        if (Schema::hasTable('sellers') && Schema::hasColumn('sellers', 'self_deactivated')) {
            Schema::table('sellers', fn (Blueprint $t) => $t->dropColumn('self_deactivated'));
        }
        // 24. Deleted static files are not restored (they were unused).
        // 23. Scheduled report runs (the scheduled_reports table itself goes with step 18)
        Schema::dropIfExists('scheduled_report_deliveries');
        Schema::dropIfExists('scheduled_report_runs');
        // 18. Panel usability
        Schema::dropIfExists('admin_preferences');
        Schema::dropIfExists('order_staff_notes');
        Schema::dropIfExists('scheduled_reports');
        Schema::dropIfExists('notification_channel_settings');
        foreach (['low_stock_limit', 'low_stock_notified_at'] as $column) {
            if (Schema::hasTable('product_variants') && Schema::hasColumn('product_variants', $column)) {
                Schema::table('product_variants', fn (Blueprint $t) => $t->dropColumn($column));
            }
        }
        // 17. Seller-wise invoices
        Schema::dropIfExists('order_seller_invoices');
        if (Schema::hasTable('settings')) {
            DB::table('settings')->where('variable', 'seller_wise_invoice')->delete();
        }
        // 16. Zone Super Admins
        if (Schema::hasTable('admins') && Schema::hasColumn('admins', 'zone_ids')) {
            Schema::table('admins', fn (Blueprint $t) => $t->dropColumn('zone_ids'));
        }
        // 15. Activity logs
        Schema::dropIfExists('activity_logs');
        if (Schema::hasTable('settings')) {
            DB::table('settings')->where('variable', 'activity_log_retention_days')->delete();
        }
        // 14. POS customer owner
        if (Schema::hasTable('pos_users') && Schema::hasColumn('pos_users', 'seller_id')) {
            Schema::table('pos_users', fn (Blueprint $t) => $t->dropColumn('seller_id'));
        }
        // 13. Product videos + reels
        foreach (['reel_reports', 'reel_views', 'reel_saves', 'reel_likes', 'reel_products', 'reels', 'product_videos'] as $tbl) {
            Schema::dropIfExists($tbl);
        }
        // 12. Spin the wheel + scratch cards
        foreach (['scratch_cards', 'scratch_card_rewards', 'reward_spins', 'spin_wheel_segments', 'spin_wheel_campaigns'] as $tbl) {
            Schema::dropIfExists($tbl);
        }
        if (Schema::hasTable('settings')) {
            DB::table('settings')->whereIn('variable', ['spin_wheel', 'scratch_cards', 'product_video', 'reels'])->delete();
        }
        if (Schema::hasTable('permissions')) {
            $ids = DB::table('permissions')->whereIn('name', ['manage_rewards', 'manage_reels'])->pluck('id');
            if (Schema::hasTable('role_has_permissions')) {
                DB::table('role_has_permissions')->whereIn('permission_id', $ids)->delete();
            }
            DB::table('permissions')->whereIn('id', $ids)->delete();
        }
        $types = ['spin_wheel_won', 'scratch_card_earned', 'reel_disabled', 'reel_deleted'];
        if (Schema::hasTable('notification_template_translations') && Schema::hasTable('notification_templates')) {
            DB::table('notification_template_translations')->whereIn('notification_template_id',
                DB::table('notification_templates')->whereIn('type', $types)->pluck('id'))->delete();
        }
        foreach (['notification_templates', 'sms_templates', 'email_templates'] as $tbl) {
            if (Schema::hasTable($tbl)) {
                DB::table($tbl)->whereIn('type', $types)->delete();
            }
        }

        // 11. Promo code cashback
        if (Schema::hasTable('orders')) {
            if (collect(Schema::getIndexes('orders'))->contains(fn ($i) => $i['name'] === 'orders_cashback_status_idx')) {
                Schema::table('orders', fn (Blueprint $t) => $t->dropIndex('orders_cashback_status_idx'));
            }
            foreach (['cashback_redeemed_early', 'cashback_credited_at', 'cashback_status', 'cashback_amount'] as $col) {
                if (Schema::hasColumn('orders', $col)) {
                    Schema::table('orders', fn (Blueprint $t) => $t->dropColumn($col));
                }
            }
        }
        if (Schema::hasTable('promo_codes') && Schema::hasColumn('promo_codes', 'benefit_type')) {
            Schema::table('promo_codes', fn (Blueprint $t) => $t->dropColumn('benefit_type'));
        }
        if (Schema::hasTable('notification_template_translations') && Schema::hasTable('notification_templates')) {
            DB::table('notification_template_translations')->whereIn('notification_template_id',
                DB::table('notification_templates')->whereIn('type', ['cashback_credited', 'cashback_redeemed'])->pluck('id'))->delete();
        }
        foreach (['notification_templates', 'sms_templates', 'email_templates'] as $tbl) {
            if (Schema::hasTable($tbl)) {
                DB::table($tbl)->whereIn('type', ['cashback_credited', 'cashback_redeemed'])->delete();
            }
        }

        // 10. AI seller access, usage per seller, chat tags
        if (Schema::hasTable('ai_usage_logs') && Schema::hasColumn('ai_usage_logs', 'seller_id')) {
            Schema::table('ai_usage_logs', function (Blueprint $t) {
                $t->dropIndex('ai_usage_logs_seller_month_idx');
                $t->dropColumn('seller_id');
            });
        }
        if (Schema::hasTable('chat_conversations')) {
            foreach (['ai_tags', 'ai_issue', 'ai_tagged_at'] as $column) {
                if (Schema::hasColumn('chat_conversations', $column)) {
                    Schema::table('chat_conversations', fn (Blueprint $t) => $t->dropColumn($column));
                }
            }
        }
        if (Schema::hasTable('settings')) {
            DB::table('settings')->where('variable', 'ai_seller_access')->delete();
        }
        // 9. Customer business details
        Schema::dropIfExists('user_business_details');
        if (Schema::hasTable('orders')) {
            foreach (['business_legal_name', 'business_tax_id'] as $column) {
                if (Schema::hasColumn('orders', $column)) {
                    Schema::table('orders', fn (Blueprint $t) => $t->dropColumn($column));
                }
            }
        }
        if (Schema::hasTable('settings')) {
            DB::table('settings')->whereIn('variable', array_keys(self::BUSINESS_DETAIL_SETTINGS))->delete();
        }
        // 6. Add-ons (tables, courier columns, setting and permission; installed add-on files in app/Modules stay)
        // 8. Stock alerts
        Schema::dropIfExists('product_stock_alerts');
        if (Schema::hasTable('settings')) {
            DB::table('settings')->whereIn('variable', array_keys(self::STOCK_ALERT_SETTINGS))->delete();
        }
        if (Schema::hasTable('sms_templates')) {
            DB::table('sms_templates')->whereIn('type', ['back_in_stock', 'price_drop'])->delete();
        }
        if (Schema::hasTable('notification_templates')) {
            $ids = DB::table('notification_templates')->whereIn('type', ['back_in_stock', 'price_drop'])->pluck('id');
            if ($ids->isNotEmpty() && Schema::hasTable('notification_template_translations')) {
                DB::table('notification_template_translations')->whereIn('notification_template_id', $ids)->delete();
            }
            DB::table('notification_templates')->whereIn('id', $ids)->delete();
        }
        if (Schema::hasTable('permissions')) {
            $pid = DB::table('permissions')->where('name', 'manage_stock_alerts')->value('id');
            if ($pid) {
                if (Schema::hasTable('role_has_permissions')) {
                    DB::table('role_has_permissions')->where('permission_id', $pid)->delete();
                }
                DB::table('permissions')->where('id', $pid)->delete();
            }
        }

        Schema::dropIfExists('plugins');
        Schema::dropIfExists('shipping_configurations');
        Schema::dropIfExists('seller_pickup_addresses');
        if (Schema::hasTable('order_items')) {
            $columns = array_values(array_filter(array_keys(self::ORDER_ITEM_COURIER_COLUMNS), fn ($c) => Schema::hasColumn('order_items', $c)));
            if (Schema::hasIndex('order_items', 'order_items_courier_awb_index')) {
                Schema::table('order_items', fn (Blueprint $t) => $t->dropIndex('order_items_courier_awb_index'));
            }
            if ($columns) {
                Schema::table('order_items', fn (Blueprint $t) => $t->dropColumn($columns));
            }
        }
        if (Schema::hasTable('settings')) {
            DB::table('settings')->where('variable', 'shiprocket_mode')->delete();
        }
        if (Schema::hasTable('permissions')) {
            $ids = DB::table('permissions')->where('name', 'manage_plugins')->pluck('id');
            if (Schema::hasTable('role_has_permissions')) {
                DB::table('role_has_permissions')->whereIn('permission_id', $ids)->delete();
            }
            DB::table('permissions')->whereIn('id', $ids)->delete();
        }

        // 5. Seller page builder (pages and the permissions)
        Schema::dropIfExists('seller_pages');
        if (Schema::hasTable('permissions')) {
            $ids = DB::table('permissions')->whereIn('name', self::SELLER_PAGE_PERMISSIONS)->pluck('id');
            if (Schema::hasTable('role_has_permissions')) {
                DB::table('role_has_permissions')->whereIn('permission_id', $ids)->delete();
            }
            DB::table('permissions')->whereIn('id', $ids)->delete();
        }

        // 4. AI providers (usage log and the permission; the providers' saved keys stay, like any setting the admin made)
        Schema::dropIfExists('ai_usage_logs');
        if (Schema::hasTable('permissions')) {
            $ids = DB::table('permissions')->where('name', 'ai_settings')->pluck('id');
            if (Schema::hasTable('role_has_permissions')) {
                DB::table('role_has_permissions')->whereIn('permission_id', $ids)->delete();
            }
            DB::table('permissions')->whereIn('id', $ids)->delete();
        }


        // 3. Invoice numbering (stored numbers and the two switches)
        Schema::dropIfExists('invoice_numbers');
        if (Schema::hasTable('settings')) {
            DB::table('settings')->whereIn('variable', ['invoice_numbering_enabled', 'return_numbering_enabled'])->delete();
        }


        // 2. Chat
        Schema::dropIfExists('chat_messages');
        Schema::dropIfExists('chat_conversations');
        if (Schema::hasTable('permissions')) {
            $ids = DB::table('permissions')->whereIn('name', ['chat_list', 'chat_settings', 'seller_chat'])->pluck('id');
            if (Schema::hasTable('role_has_permissions')) {
                DB::table('role_has_permissions')->whereIn('permission_id', $ids)->delete();
            }
            DB::table('permissions')->whereIn('id', $ids)->delete();
        }
        if (Schema::hasTable('settings')) {
            DB::table('settings')->whereIn('variable', array_keys(self::CHAT_SETTINGS))->delete();
        }


        // 1. SMS gateways (the old Twilio switch stays as it was; the setting and the template are removed)
        if (Schema::hasTable('sms_templates') && Schema::hasColumn('sms_templates', 'gateway_template_ids')) {
            Schema::table('sms_templates', fn (Blueprint $t) => $t->dropColumn('gateway_template_ids'));
        }
        // 7. Cart reminder: the SMS template is removed (the merged notification template stays: it is the admin's text)
        if (Schema::hasTable('sms_templates')) {
            DB::table('sms_templates')->where('type', 'cart_reminder')->delete();
        }
        if (Schema::hasTable('sms_templates')) {
            DB::table('sms_templates')->where('type', 'customer_otp')->delete();
        }
        if (Schema::hasTable('settings')) {
            DB::table('settings')->where('variable', 'sms_gateway')->delete();
        }
    }

    /**
     * 5. Safe to re-run. Seller page builder: the pages table, its permissions and a default store page per seller
     * (sellers that already have one are left alone, so a seller's edits are never overwritten).
     */
    /** Courier columns of order_items (one Shiprocket shipment per seller's items of an order). */
    private const ORDER_ITEM_COURIER_COLUMNS = [
        'courier_provider' => ['string', 32],          // shiprocket
        'courier_config_id' => ['unsignedBigInteger'], // shipping_configurations row (account) it was booked on
        'courier_order_id' => ['string', 64],          // Shiprocket order id
        'courier_shipment_id' => ['string', 64],       // Shiprocket shipment id
        'courier_awb' => ['string', 64],               // waybill (tracking number)
        'courier_name' => ['string', 191],
        'courier_tracking_url' => ['string', 500],
        'courier_label_url' => ['string', 500],
        'courier_status' => ['string', 32],            // created | pickup_scheduled | in_transit | out_for_delivery | delivered | undelivered | rto | rto_completed | cancelled | unknown
        'courier_status_text' => ['string', 191],      // the courier's own wording
        'courier_synced_at' => ['timestamp'],
    ];

    /** 6. Safe to re-run. */
    private function addonsAndShipping(): void
    {
        if (!Schema::hasTable('plugins')) {
            Schema::create('plugins', function (Blueprint $table) {
                $table->id();
                $table->string('slug', 64)->unique();
                $table->string('name', 150);
                $table->string('version', 20)->default('1.0.0');
                $table->string('type', 32);
                $table->json('manifest')->nullable();
                $table->string('status', 16)->default('installed'); // installed | active | disabled
                $table->boolean('enabled')->default(true);
                $table->text('purchase_code')->nullable();          // encrypted
                $table->string('purchase_code_last4', 8)->nullable();
                $table->string('verify_url', 255)->nullable();
                $table->string('licence_state', 16)->default('unverified'); // valid | invalid | unverified
                $table->string('licence_message', 255)->nullable();
                $table->text('licence_token')->nullable();          // encrypted
                $table->string('licence_username', 191)->nullable();
                $table->timestamp('licence_verified_at')->nullable();
                $table->timestamp('licence_checked_at')->nullable();
                $table->unsignedBigInteger('installed_by')->nullable();
                $table->timestamp('installed_at')->nullable();
                $table->text('last_error')->nullable();
                $table->timestamps();
                $table->index(['type', 'enabled']);
            });
        }

        if (!Schema::hasTable('shipping_configurations')) {
            Schema::create('shipping_configurations', function (Blueprint $table) {
                $table->id();
                $table->string('provider', 64);
                $table->unsignedBigInteger('seller_id')->default(0); // 0 = admin's account
                $table->text('api_key')->nullable();
                $table->text('secret_key')->nullable();
                $table->text('webhook_secret_key')->nullable();
                $table->string('additional_data_1', 191)->nullable();
                $table->string('additional_data_2', 191)->nullable();
                $table->string('payment_mode', 32)->nullable();
                $table->string('username', 191)->nullable();
                $table->text('password')->nullable();
                $table->boolean('status')->default(true);
                $table->json('extra')->nullable();
                $table->timestamps();
                $table->unique(['provider', 'seller_id']);
            });
        }

        if (!Schema::hasTable('seller_pickup_addresses')) {
            Schema::create('seller_pickup_addresses', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('seller_id')->unique();
                $table->string('name', 100)->nullable();
                $table->string('email', 191)->nullable();
                $table->string('phone', 20)->nullable();
                $table->string('address', 255)->nullable();
                $table->string('address_2', 255)->nullable();
                $table->string('city', 100)->nullable();
                $table->string('state', 100)->nullable();
                $table->string('pincode', 12)->nullable();
                $table->string('country', 64)->nullable();
                $table->timestamps();
            });
        }

        if (Schema::hasTable('order_items')) {
            foreach (self::ORDER_ITEM_COURIER_COLUMNS as $column => $type) {
                if (!Schema::hasColumn('order_items', $column)) {
                    Schema::table('order_items', function (Blueprint $t) use ($column, $type) {
                        $t->{$type[0]}(...array_merge([$column], array_slice($type, 1)))->nullable();
                    });
                }
            }
            if (!Schema::hasIndex('order_items', ['courier_awb'])) {
                Schema::table('order_items', fn (Blueprint $t) => $t->index('courier_awb', 'order_items_courier_awb_index'));
            }
        }

        if (Schema::hasTable('settings') && !DB::table('settings')->where('variable', 'shiprocket_mode')->exists()) {
            DB::table('settings')->insert(['variable' => 'shiprocket_mode', 'value' => 'disabled']);
        }

        if (Schema::hasTable('permissions') && Schema::hasTable('permission_categories')) {
            $categoryId = DB::table('permission_categories')->where('name', 'system')->value('id')
                ?: DB::table('permission_categories')->insertGetId(['name' => 'system', 'guard_name' => 'web', 'created_at' => now(), 'updated_at' => now()]);
            $permissionId = DB::table('permissions')->where('name', 'manage_plugins')->value('id')
                ?: DB::table('permissions')->insertGetId(['name' => 'manage_plugins', 'guard_name' => 'web', 'category_id' => $categoryId, 'created_at' => now(), 'updated_at' => now()]);
            foreach ([1, 2] as $roleId) {
                if (Schema::hasTable('role_has_permissions') && DB::table('roles')->where('id', $roleId)->exists()) {
                    DB::table('role_has_permissions')->insertOrIgnore(['permission_id' => $permissionId, 'role_id' => $roleId]);
                }
            }
        }
    }

    private function sellerPages(): void
    {
        if (!Schema::hasTable('seller_pages')) {
            Schema::create('seller_pages', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('seller_id');
                $table->unsignedBigInteger('module_id')->default(1);
                $table->string('name', 191);
                $table->string('slug', 191);
                $table->json('title')->nullable();              // {langId: text}; empty = the store name
                $table->json('settings')->nullable();           // header icons: show_search, show_share, show_cart, ...
                $table->string('header_color', 20)->nullable();
                $table->string('title_color', 20)->nullable();
                $table->string('header_color_dark', 20)->nullable();
                $table->string('title_color_dark', 20)->nullable();
                $table->longText('draft_json')->nullable();
                $table->longText('published_json')->nullable();
                $table->string('status', 20)->default('draft'); // draft | published
                $table->boolean('is_active')->default(true);
                $table->boolean('is_default')->default(false);  // the seller's store page
                $table->timestamp('published_at')->nullable();
                $table->timestamp('scheduled_publish_at')->nullable();
                $table->timestamp('starts_at')->nullable();
                $table->timestamp('ends_at')->nullable();
                $table->unsignedBigInteger('fallback_page_id')->nullable();
                $table->timestamps();
                $table->unique(['seller_id', 'slug']);
                $table->index(['seller_id', 'is_default']);
            });
        }

        // Scheduling columns (installs that created the table before they were added).
        foreach (['scheduled_publish_at', 'starts_at', 'ends_at'] as $column) {
            if (!Schema::hasColumn('seller_pages', $column)) {
                Schema::table('seller_pages', fn (Blueprint $t) => $t->timestamp($column)->nullable());
            }
        }
        if (!Schema::hasColumn('seller_pages', 'fallback_page_id')) {
            Schema::table('seller_pages', fn (Blueprint $t) => $t->unsignedBigInteger('fallback_page_id')->nullable());
        }

        if (Schema::hasTable('permissions') && Schema::hasTable('permission_categories')) {
            $categoryId = DB::table('permission_categories')->where('name', 'seller_panel')->value('id')
                ?: DB::table('permission_categories')->insertGetId(['name' => 'seller_panel', 'guard_name' => 'web', 'created_at' => now(), 'updated_at' => now()]);
            foreach (self::SELLER_PAGE_PERMISSIONS as $name) {
                $permissionId = DB::table('permissions')->where('name', $name)->value('id')
                    ?: DB::table('permissions')->insertGetId(['name' => $name, 'guard_name' => 'web', 'category_id' => $categoryId, 'created_at' => now(), 'updated_at' => now()]);
                // Seller role (3)
                if (Schema::hasTable('role_has_permissions') && DB::table('roles')->where('id', 3)->exists()) {
                    DB::table('role_has_permissions')->insertOrIgnore(['permission_id' => $permissionId, 'role_id' => 3]);
                }
            }
        }

        if (Schema::hasTable('sellers')) {
            $have = DB::table('seller_pages')->where('is_default', 1)->pluck('seller_id')->flip();
            DB::table('sellers')->select('id', 'module_id')->orderBy('id')->chunk(500, function ($sellers) use ($have) {
                $rows = [];
                foreach ($sellers as $seller) {
                    if (!isset($have[$seller->id])) {
                        $rows[] = \App\Models\SellerPage::defaultRow((int) $seller->id, (int) $seller->module_id);
                    }
                }
                if ($rows) {
                    DB::table('seller_pages')->insertOrIgnore($rows);
                }
            });
        }
    }

    /**
     * 4. Safe to re-run. AI providers as in SnapBuy: OpenAI, Anthropic Claude, Gemini, Groq, DeepSeek, xAI, Mistral,
     * OpenRouter, Together and any OpenAI-compatible service. The old Gemini key (`text_gen_key`) keeps working: it is
     * read as the Gemini provider's key until the first save in AI Settings moves it into `ai_providers` (encrypted).
     */
    private function aiProviders(): void
    {
        if (!Schema::hasTable('ai_usage_logs')) {
            Schema::create('ai_usage_logs', function (Blueprint $table) {
                $table->id();
                $table->string('feature', 60);
                $table->string('provider', 30);
                $table->string('model', 120)->nullable();
                $table->unsignedBigInteger('user_id')->nullable();
                $table->unsignedInteger('input_tokens')->nullable();
                $table->unsignedInteger('output_tokens')->nullable();
                $table->unsignedInteger('duration_ms')->default(0);
                $table->boolean('ok')->default(true);
                $table->string('error', 500)->nullable();
                $table->timestamps();
                $table->index(['created_at', 'feature']);
            });
        }

        if (Schema::hasTable('permissions') && Schema::hasTable('permission_categories')) {
            $categoryId = DB::table('permission_categories')->where('name', 'system')->value('id')
                ?: DB::table('permission_categories')->insertGetId(['name' => 'system', 'guard_name' => 'web', 'created_at' => now(), 'updated_at' => now()]);
            $permissionId = DB::table('permissions')->where('name', 'ai_settings')->value('id')
                ?: DB::table('permissions')->insertGetId(['name' => 'ai_settings', 'guard_name' => 'web', 'category_id' => $categoryId, 'created_at' => now(), 'updated_at' => now()]);
            foreach ([1, 2] as $roleId) { // Super Admin, Admin
                if (Schema::hasTable('role_has_permissions') && DB::table('roles')->where('id', $roleId)->exists()) {
                    DB::table('role_has_permissions')->insertOrIgnore(['permission_id' => $permissionId, 'role_id' => $roleId]);
                }
            }
        }
    }

    /** 1. Safe to re-run: the setting is created only when missing, the column and template only when missing. */
    private function smsGateways(): void
    {
        if (Schema::hasTable('settings') && !DB::table('settings')->where('variable', 'sms_gateway')->exists()) {
            $twilioOn = (string) DB::table('settings')->where('variable', 'twilio_method')->value('value') === '1';
            $row = ['variable' => 'sms_gateway', 'value' => $twilioOn ? 'twilio' : ''];
            if (Schema::hasColumn('settings', 'created_at')) {
                $row += ['created_at' => now(), 'updated_at' => now()];
            }
            DB::table('settings')->insert($row);
        }
        if (Schema::hasTable('sms_templates') && !Schema::hasColumn('sms_templates', 'gateway_template_ids')) {
            Schema::table('sms_templates', fn (Blueprint $t) => $t->json('gateway_template_ids')->nullable()->after('type'));
        }
        if (Schema::hasTable('sms_templates') && !DB::table('sms_templates')->where('type', 'customer_otp')->exists()) {
            DB::table('sms_templates')->insert([
                'title' => 'Verification code',
                'message' => '[OTP] is your verification code from [Store Name]. Do not share it with anyone.',
                'type' => 'customer_otp',
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }
    }

    /** 2. Safe to re-run: tables, permissions, grants and settings are created only when missing. */
    private function chat(): void
    {
        if (!Schema::hasTable('chat_conversations')) {
            Schema::create('chat_conversations', function (Blueprint $table) {
                $table->id();
                // admin_customer | admin_seller | admin_delivery_boy | customer_seller | customer_delivery_boy | seller_delivery_boy
                $table->string('relation', 32);
                $table->string('kind', 10)->default('support'); // support | order
                $table->unsignedBigInteger('module_id')->nullable();
                $table->unsignedBigInteger('order_id')->nullable();
                $table->unsignedBigInteger('user_id')->nullable();          // customer
                $table->unsignedBigInteger('seller_id')->nullable();
                $table->unsignedBigInteger('delivery_boy_id')->nullable();
                $table->string('status', 10)->default('open');              // open | closed
                $table->text('last_message')->nullable();
                $table->string('last_sender_type', 20)->nullable();
                $table->timestamp('last_message_at')->nullable();
                $table->timestamps();
                $table->index(['relation', 'user_id']);
                $table->index(['relation', 'seller_id']);
                $table->index(['relation', 'delivery_boy_id']);
                $table->index('order_id');
                $table->index('last_message_at');
            });
        }
        if (!Schema::hasTable('chat_messages')) {
            Schema::create('chat_messages', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('conversation_id');
                $table->string('sender_type', 20);                          // admin | customer | seller | delivery_boy
                $table->unsignedBigInteger('sender_id');                    // admins.id / users.id / sellers.id / delivery_boys.id
                $table->unsignedBigInteger('sender_staff_id')->nullable();  // the panel login that typed it (admin / seller staff)
                $table->text('message')->nullable();
                $table->string('attachment')->nullable();
                $table->string('attachment_type', 10)->nullable();          // image | video | audio | file
                $table->string('attachment_name', 190)->nullable();         // original file name (documents)
                $table->unsignedInteger('attachment_size')->nullable();     // bytes
                $table->timestamp('read_at')->nullable();
                $table->timestamps();
                $table->index(['conversation_id', 'id']);
                $table->index(['conversation_id', 'read_at']);
            });
        }

        // Video, audio and document attachments (tables created before these columns existed get them here).
        if (Schema::hasTable('chat_messages') && !Schema::hasColumn('chat_messages', 'attachment_type')) {
            Schema::table('chat_messages', function (Blueprint $table) {
                $table->string('attachment_type', 10)->nullable()->after('attachment');
                $table->string('attachment_name', 190)->nullable()->after('attachment_type');
                $table->unsignedInteger('attachment_size')->nullable()->after('attachment_name');
            });
        }

        // "Delete message": the row and its file stay, the chat only shows it as deleted.
        if (Schema::hasTable('chat_messages') && !Schema::hasColumn('chat_messages', 'deleted_at')) {
            Schema::table('chat_messages', function (Blueprint $table) {
                $table->timestamp('deleted_at')->nullable()->after('read_at');
            });
        }

        // "Edit message": original_message keeps the text as first sent.
        if (Schema::hasTable('chat_messages') && !Schema::hasColumn('chat_messages', 'edited_at')) {
            Schema::table('chat_messages', function (Blueprint $table) {
                $table->timestamp('edited_at')->nullable()->after('read_at');
                $table->text('original_message')->nullable()->after('message');
            });
        }

        // "Reply to a message" (like WhatsApp): the message this one answers (same conversation).
        if (Schema::hasTable('chat_messages') && !Schema::hasColumn('chat_messages', 'reply_to_id')) {
            Schema::table('chat_messages', function (Blueprint $table) {
                $table->unsignedBigInteger('reply_to_id')->nullable()->after('message');
            });
        }

        if (Schema::hasTable('permissions') && Schema::hasTable('permission_categories')) {
            $categoryId = DB::table('permission_categories')->where('name', 'chat')->value('id')
                ?: DB::table('permission_categories')->insertGetId(['name' => 'chat', 'guard_name' => 'web', 'created_at' => now(), 'updated_at' => now()]);
            $sellerCategoryId = DB::table('permission_categories')->where('name', 'seller_panel')->value('id') ?: $categoryId;
            // Super Admin (1) and Admin (2) get the admin chat permissions; the Seller role (3) gets seller_chat.
            foreach (['chat_list' => [$categoryId, [1, 2]], 'chat_settings' => [$categoryId, [1, 2]], 'seller_chat' => [$sellerCategoryId, [3]]] as $name => [$category, $roleIds]) {
                $permissionId = DB::table('permissions')->where('name', $name)->value('id')
                    ?: DB::table('permissions')->insertGetId(['name' => $name, 'guard_name' => 'web', 'category_id' => $category, 'created_at' => now(), 'updated_at' => now()]);
                foreach ($roleIds as $roleId) {
                    if (Schema::hasTable('role_has_permissions') && DB::table('roles')->where('id', $roleId)->exists()) {
                        DB::table('role_has_permissions')->insertOrIgnore(['permission_id' => $permissionId, 'role_id' => $roleId]);
                    }
                }
            }
        }

        if (Schema::hasTable('settings')) {
            $timestamps = Schema::hasColumn('settings', 'created_at');
            foreach (self::CHAT_SETTINGS as $variable => $value) {
                if (!DB::table('settings')->where('variable', $variable)->exists()) {
                    DB::table('settings')->insert(['variable' => $variable, 'value' => $value] + ($timestamps ? ['created_at' => now(), 'updated_at' => now()] : []));
                }
            }
        }
    }

    /** 3. Safe to re-run: the table and the switches are created only when missing; an admin's choice is kept. */
    private function invoiceNumbering(): void
    {
        if (!Schema::hasTable('invoice_numbers')) {
            Schema::create('invoice_numbers', function (Blueprint $table) {
                $table->id();
                $table->string('doc_type', 20);                 // invoice | return
                $table->unsignedBigInteger('seller_id')->default(0); // 0 = admin invoice
                $table->unsignedBigInteger('ref_id');           // order id / POS return id
                $table->string('period', 10);                   // counter period: all | 2026 | 2026-12 | 2026-12-02
                $table->unsignedBigInteger('sequence');
                $table->string('number', 100);
                $table->timestamps();
                $table->unique(['doc_type', 'seller_id', 'ref_id'], 'invoice_numbers_document_unique');
                $table->index(['doc_type', 'seller_id', 'period', 'sequence'], 'invoice_numbers_counter_idx');
            });
        }
        if (Schema::hasTable('settings')) {
            $timestamps = Schema::hasColumn('settings', 'created_at');
            foreach (['invoice_numbering_enabled', 'return_numbering_enabled'] as $variable) {
                if (!DB::table('settings')->where('variable', $variable)->exists()) {
                    DB::table('settings')->insert(['variable' => $variable, 'value' => '0'] + ($timestamps ? ['created_at' => now(), 'updated_at' => now()] : []));
                }
            }
        }
    }

    private function sellerWiseInvoice(): void
    {
        if (!Schema::hasTable('order_seller_invoices')) {
            Schema::create('order_seller_invoices', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('order_id');
                $table->unsignedBigInteger('seller_id');
                $table->unsignedSmallInteger('sequence');           // invoice "<no>-<sequence>"
                // The seller's share at checkout (invoices are worked out again from the order's current figures).
                $table->decimal('items_total', 12, 2)->default(0);
                $table->decimal('delivery_charge', 12, 2)->default(0);
                $table->decimal('additional_charges_total', 12, 2)->default(0);
                $table->decimal('promo_discount', 12, 2)->default(0);
                $table->decimal('wallet_balance', 12, 2)->default(0);
                $table->decimal('cashback_amount', 12, 2)->default(0);
                $table->decimal('final_total', 12, 2)->default(0);
                $table->timestamps();
                $table->unique(['order_id', 'seller_id'], 'order_seller_invoices_order_seller_unique');
                $table->index('seller_id');
            });
        }
        if (Schema::hasTable('settings') && !DB::table('settings')->where('variable', 'seller_wise_invoice')->exists()) {
            $timestamps = Schema::hasColumn('settings', 'created_at');
            DB::table('settings')->insert(['variable' => 'seller_wise_invoice', 'value' => '0'] + ($timestamps ? ['created_at' => now(), 'updated_at' => now()] : []));
        }
    }
};
