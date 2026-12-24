<?php

use App\Support\HomeBuilder\LayoutFactory;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Laravel\Passport\ClientRepository;

/**
 * Version 4.0.4 - Home Builder & Page Builder (per module).
 *
 *  1. home_layouts, page_layouts, home_layout_templates tables (all module-scoped).
 *  2. Each module's legacy home content - sliders, offer images, featured sections and the
 *     category / seller / country / brand home lists - is converted into that module's default,
 *     published home layout, in the order the apps rendered it. Modules without legacy content get
 *     the default theme (LayoutFactory::defaultTheme). Fresh installs get the default theme too.
 *  3. Permissions: home_builder_* / page_builder_* replace home_slider_image_*, new_offer_image_*
 *     and featured_section_* (granted to the roles that had the old ones).
 *  4. The legacy tables (sliders, offers, sections, section_translations) and the home-list settings
 *     are removed - only after every module was converted.
 *
 *  5. Advanced tax system (see advancedTax()): the existing `taxes` table becomes the Tax Categories
 *     list (code + description), tax_rules / tax_rule_components hold what each jurisdiction charges,
 *     order_items.tax_breakdown snapshots the per-component tax, and every old tax gets one rule
 *     (default country, whole country, any place of supply) so rates stay exactly as they were.
 *
 *  6. Promo codes (see promoCodes()): applicable_type + promo_code_users (user-wise codes) and
 *     is_hidden (hidden codes, usable only by typing the code). Existing codes stay visible, for all.
 *
 *  7. orders: nullable courier_name, tracking_number, tracking_url (external parcel tracking links).
 *
 *  8. FSSAI Lic. Image removed from Store Settings (see removeFssaiLicImage()): the `fssai_lic_img` setting,
 *     its uploaded file(s) in the fssai_lic_img/ folder (local and external storage) and their Media rows.
 *
 *  9. delivery_boys.deleted_at: delivery boys are soft-deleted (kept for orders, cash collections and payouts).
 *
 * 10. order_items.commission_percentage: the seller's commission % saved when the order is placed, so a later admin rate
 *     change cannot change an order already placed (see commissionSnapshot()).
 *
 * 11. Passport personal access client for customer logins (see customerPersonalAccessClient()).
 *
 * 12. Category-wise commission (see categoryWiseCommission()): commission_rules (rate in % of the taxable value per
 *     category and per seller x category), the rate + amount snapshot columns on order_items, sellers.commission as
 *     decimal(5,2), reversal rows (type) on the commission ledger so a return after payout takes the money back, and
 *     order_items.delivered_at (the return window counts from delivery).
 *
 * 13. payment_claims: one row per gateway payment that was processed. The unique key on (gateway, reference) makes
 *     "process this payment once" atomic (see App\Services\PaymentGuard), which a read-then-insert on `transactions`
 *     cannot do.
 *
 * 14. users.email_verification_sent_at: when the email / forgot-password code was sent, so codes expire after 10 minutes.
 *
 * 15. settings.jsonFile (Firebase service account) is blanked; the file stays in config/firebase.json only.
 *
 * 16. Panel text fixes (see panelTextFixes()): corrected English texts in the stored language copies
 *     (languages.json_data), which the panel reads instead of resources/lang/en.json.
 *
 * 17. Invoice & delivery receipt settings (see invoiceSettings()): the admin values are new `settings` rows (inserted only
 *     when missing, so a re-run never overwrites what the admin saved), and seller_invoice_settings holds each seller's
 *     own copy (JSON). Every existing seller without a copy gets the admin defaults once. POS invoice settings (pos_*)
 *     are per seller only (built-in defaults, no admin rows): each seller's old thermal print settings
 *     (sellers.thermal_paper_width, sellers.invoice_logo) are copied into the seller's copy once.
 * 18. Self pickup SMS templates (see selfPickupSmsTemplates()): customer_order_self_pickup_pending,
 *     customer_order_ready_for_pickup and customer_order_picked_up are added when missing (editable like the others).
 * 19. Seller category access (see sellerCategoryAccess()): sellers.category_access ('all' = every active category of the
 *     seller's module, resolved live so new categories are included; 'selected' = the sellers.categories list plus the
 *     sub-categories of each chosen category). Existing sellers get 'selected' (their lists keep working unchanged), and
 *     the `seller_default_category_access` setting (default 'all') is added when missing: the choice new sellers start with.
 * 20. Registration resubmission (see registrationResubmission()): sellers / delivery_boys get can_resubmit and
 *     resubmitted_at (when a request was sent again). A rejected request (status 2) may always be corrected and sent
 *     again; "reject permanently" is Blocked (status 4). can_resubmit mirrors it for older clients (1 / 0), and earlier
 *     permanent rejections (status 2 + can_resubmit 0) become status 4. registration_rejections keeps a short history
 *     per request (number, date, reason, permanent flag only). Existing rejected sellers / riders with a reason get one
 *     history row (#1) when they have none yet.
 *
 * 21. Panel language sync (see panelLanguageSync()): the stored English panel copy (languages.system_type 4, code en)
 *     gets the panel text keys it is missing (public/sample-file/panel.json). Other languages are managed by the admin
 *     (Languages page); until translated, the panel shows the English fallback. Existing texts are never changed.
 *
 * 22. languages.seeded_json: the sample-file JSON LanguageSeeder last applied to the row. The seeder compares it with the
 * 20. languages.seeded_json: the sample-file JSON LanguageSeeder last applied to the row. The seeder compares it with the
 *     row and the new sample file to tell a key an admin edited from one that is still the shipped text.
 *
 * 24. Dashboard indexes (see dashboardIndexes()): orders, order_items, product_ratings, user_tokens and users get the
 *     indexes the admin dashboard aggregates (GET /api/dashboard) need. Each is added only when missing.
 *
 * 25. Lookup indexes (see lookupIndexes()): (owner id, language_id) on the product, category, attribute, seller, brand,
 *     tax and country translation tables, and (delivery_boy_id, active_status) on orders. Each is added only when missing.
 *
 * 26. Report permissions (see reportPermissions()): one permission per report (report_sales, report_orders, ...) in the
 *     Role editor. Roles that held sales_reports (the old key to every report) get all of them so nobody loses access;
 *     untick the sensitive ones in Roles > Permissions.
 *
 * 27. Login proof on (see loginProofDefault()): the `require_login_proof` setting is inserted as 1 when missing or blank,
 *     so customer login and sign-up need a verified phone / Google / Apple proof. An owner who switched it off (0) keeps 0.
 *
 * 28. Seller ownership and customer privacy (see sellerOwnershipAndPrivacy()): brands.seller_id and taxes.seller_id (nullable;
 *     a brand / tax a seller adds belongs to it, existing rows stay admin-owned), and the `customer_privacy` switch of every
 *     existing seller is set to 1 once, so sellers keep seeing customer details until an admin turns it off per seller.
 *
 * 29. Google Play subscription id (see planAndroidProduct()): subscription_plans.android_product_id, the Play product a purchase
 *     token is checked against (like ios_product_id for Apple).
 *
 * 30. POS operations, Seller roles and Seller users (see posOperations()): pos_registers (cash register sessions:
 *     opening cash, counted / expected cash, difference), pos_cash_movements (cash in / out during a session), pos_returns
 *     + pos_return_items (refunds of POS bills, with restock), nullable pos_orders.pos_register_id / admin_id (who sold it,
 *     in which session); sellers.pos_register_enabled (seller setting "use open / close register", default 1); Seller
 *     roles and users: nullable roles.seller_id (a role a seller made for its own users; NULL = system / admin role),
 *     nullable admins.seller_id (the seller a seller user works for; NULL for everyone else), seller_users (name, mobile,
 *     status of each seller user), and the seller_* permissions (category seller_panel, granted to the Seller role) so
 *     every seller menu item and operation can be given to a Seller role (App\Support\SellerUserAccess::NEW_PERMISSIONS).
 *     An earlier draft of this step (pos_operators table, fixed "POS Operator" role, seller_staff table) is removed or
 *     renamed when found. Tables, columns, indexes and permission rows are added only when missing.
 *
 * 31. Tax on POS bills (see posTax()): rate, amount and "included in price" per item, total tax per bill.
 *
 * 32. POS retry key (see posClientRef()): nullable pos_orders.client_ref (a key the POS sends per payment attempt) with
 *     a unique index on (store_id, client_ref), so a retried sale returns the bill already made instead of a second one.
 *
 * 33. Per-user notification read state (see panelNotificationReads()): panel_notification_reads (notification_id,
 *     admin_id, read_at; unique per pair). Seller users read their seller's panel notifications; marking one read stores
 *     a row here for that user only, so the seller's own unread state is left alone.
 * 30. Report permissions (see reportPermissions()): one permission per report (report_sales, report_orders, ...) in the
 *     Role editor. Roles that held sales_reports (the old key to every report) get all of them so nobody loses access;
 *     untick the sensitive ones in Roles > Permissions.
 *
 * 31. Login proof on (see loginProofDefault()): the `require_login_proof` setting is inserted as 1 when missing or blank,
 *     so customer login and sign-up need a verified phone / Google / Apple proof. An owner who switched it off (0) keeps 0.
 *
 * 32. Seller ownership and customer privacy (see sellerOwnershipAndPrivacy()): brands.seller_id and taxes.seller_id (nullable;
 *     a brand / tax a seller adds belongs to it, existing rows stay admin-owned), and the `customer_privacy` switch of every
 *     existing seller is set to 1 once, so sellers keep seeing customer details until an admin turns it off per seller.
 *
 * 33. Google Play subscription id (see planAndroidProduct()): subscription_plans.android_product_id, the Play product a purchase
 *     token is checked against (like ios_product_id for Apple).
 *
 * 34. Passport clients bound to their user table (see bindPassportClientProviders()): every client without a provider gets
 *     one (`users` for "eMarket Customers", `admin_users` for the rest).
 *
 * 35. Seller wallet actor (see sellerWalletActor()): nullable seller_wallet_transactions.admin_id, the panel login that made a
 *     manual entry in a seller's wallet. Older rows and system entries (earnings, withdrawals) have none.
 *
 * Safe to re-run: every step is guarded, and a module that already has a layout is left alone.
 */
return new class extends Migration
{
    private const LEGACY_SETTINGS = [
        'is_category_section_in_homepage', 'count_category_section_in_homepage',
        'is_brand_section_in_homepage', 'count_brand_section_in_homepage',
        'is_seller_section_in_homepage', 'count_seller_section_in_homepage',
        'is_country_section_in_homepage', 'count_country_section_in_homepage',
    ];

    public function up(): void
    {
        // 1. Tables ---------------------------------------------------------------------------
        if (!Schema::hasTable('home_layouts')) {
            Schema::create('home_layouts', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('module_id')->default(1)->index();
                $table->string('name', 191);
                $table->enum('home_type', ['module', 'category'])->default('module');
                $table->enum('status', ['draft', 'published'])->default('draft');
                $table->boolean('is_active')->default(true);
                $table->boolean('is_default')->default(false);
                $table->json('category_ids')->nullable();
                $table->json('draft_json')->nullable();
                $table->json('published_json')->nullable();
                $table->json('category_layouts_draft')->nullable();
                $table->json('category_layouts_published')->nullable();
                $table->json('category_tabs_draft')->nullable();
                $table->json('category_tabs_published')->nullable();
                $table->timestamp('published_at')->nullable();
                // Publish the draft at this time (UTC).
                $table->timestamp('scheduled_publish_at')->nullable();
                // Live window (UTC). Outside it the layout is not served.
                $table->timestamp('starts_at')->nullable();
                $table->timestamp('ends_at')->nullable();
                // Alternate home page that takes over once ends_at has passed.
                $table->unsignedBigInteger('fallback_layout_id')->nullable()->index();
                $table->timestamps();

                $table->index(['module_id', 'status', 'is_active'], 'home_layouts_resolution_idx');
                $table->foreign('module_id')->references('id')->on('modules')->cascadeOnDelete();
            });
        }

        if (!Schema::hasTable('page_layouts')) {
            Schema::create('page_layouts', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('module_id')->default(1)->index();
                $table->string('name', 191);
                $table->string('slug', 191);
                $table->json('title')->nullable();
                $table->enum('status', ['draft', 'published'])->default('draft');
                $table->boolean('is_active')->default(true);
                $table->string('header_color', 9)->default('#FFFFFF');
                $table->string('title_color', 9)->nullable();
                $table->string('header_color_dark', 9)->nullable();
                $table->string('title_color_dark', 9)->nullable();
                $table->json('draft_json')->nullable();
                $table->json('published_json')->nullable();
                $table->timestamp('published_at')->nullable();
                $table->timestamps();

                $table->unique(['module_id', 'slug']);
                $table->index(['status', 'is_active'], 'page_layouts_resolution_idx');
                $table->foreign('module_id')->references('id')->on('modules')->cascadeOnDelete();
            });
        }

        // Dark-theme page colours (blank = the app uses its own dark colour); for installs that already ran step 1.
        if (Schema::hasTable('page_layouts')) {
            Schema::table('page_layouts', function (Blueprint $table) {
                if (!Schema::hasColumn('page_layouts', 'header_color_dark')) {
                    $table->string('header_color_dark', 9)->nullable()->after('title_color');
                }
                if (!Schema::hasColumn('page_layouts', 'title_color_dark')) {
                    $table->string('title_color_dark', 9)->nullable()->after('header_color_dark');
                }
            });
        }

        // Auto-assign delivery boy: audit + in-flight state of the offer rounds (the 4.0.2 migration no longer
        // creates it). No existing table/FK is touched.
        if (!Schema::hasTable('delivery_assignment_attempts')) {
            Schema::create('delivery_assignment_attempts', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('order_id')->index();
                $table->unsignedBigInteger('delivery_boy_id')->index();
                $table->unsignedInteger('round_number')->default(1);
                $table->enum('status', ['offered', 'accepted', 'rejected', 'timeout', 'withdrawn', 'manual_override'])->default('offered');
                $table->decimal('distance_km', 8, 2)->nullable();
                $table->timestamp('offered_at')->nullable();
                $table->timestamp('responded_at')->nullable();
                $table->timestamps();

                if (Schema::hasTable('orders')) {
                    $table->foreign('order_id')->references('id')->on('orders')->onDelete('cascade');
                }
                if (Schema::hasTable('delivery_boys')) {
                    $table->foreign('delivery_boy_id')->references('id')->on('delivery_boys')->onDelete('cascade');
                }
            });
        }

        if (!Schema::hasTable('home_layout_templates')) {
            Schema::create('home_layout_templates', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('module_id')->default(1)->index();
                $table->string('name', 191);
                $table->string('description', 500)->nullable();
                $table->string('icon', 32)->nullable();
                $table->string('section_type', 64)->index();
                $table->json('section_json');
                $table->unsignedBigInteger('created_by')->nullable()->index();
                $table->timestamps();

                $table->foreign('module_id')->references('id')->on('modules')->cascadeOnDelete();
            });
        }

        // 2. Per-module layouts -----------------------------------------------------------------
        $languageIds = $this->languageIds();
        $defaultLanguageId = $this->defaultLanguageId();

        foreach (DB::table('modules')->orderBy('id')->get(['id', 'name']) as $module) {
            if (DB::table('home_layouts')->where('module_id', $module->id)->exists()) {
                continue;
            }

            $legacy = $this->legacyConfig((int) $module->id, $languageIds, $defaultLanguageId);
            $config = $legacy ?? LayoutFactory::defaultTheme($languageIds);
            $name = $module->name . ($legacy ? ' Home' : ' Default Home');

            DB::table('home_layouts')->insert([
                'module_id'      => $module->id,
                'name'           => $name,
                'home_type'      => 'module',
                'status'         => 'published',
                'is_active'      => 1,
                'is_default'     => 1,
                'draft_json'     => json_encode($config),
                'published_json' => json_encode($config),
                'published_at'   => now(),
                'created_at'     => now(),
                'updated_at'     => now(),
            ]);
        }

        // 3. Permissions ------------------------------------------------------------------------
        $this->syncPermissions();

        // 4. Remove legacy home content (every module is converted at this point) -----------------
        Schema::dropIfExists('section_translations');
        Schema::dropIfExists('offers');
        Schema::dropIfExists('sections');
        Schema::dropIfExists('sliders');
        if (Schema::hasTable('settings')) {
            DB::table('settings')->whereIn('variable', self::LEGACY_SETTINGS)->delete();
        }

        // 5. Advanced tax -----------------------------------------------------------------------
        $this->advancedTax();

        // 6. User-wise & hidden promo codes -------------------------------------------------------
        $this->promoCodes();

        // 7. External parcel tracking on orders ---------------------------------------------------
        $this->parcelTracking();

        // 8. FSSAI Lic. Image removed from Store Settings -------------------------------------------
        $this->removeFssaiLicImage();

        // 9. Soft-deleted delivery boys -------------------------------------------------------------
        if (Schema::hasTable('delivery_boys') && !Schema::hasColumn('delivery_boys', 'deleted_at')) {
            Schema::table('delivery_boys', fn (Blueprint $t) => $t->softDeletes());
        }

        // 10. Seller commission % snapshot on order items -----------------------------------------------
        $this->commissionSnapshot();

        // 11. Passport personal access client for customer logins ---------------------------------------
        $this->customerPersonalAccessClient();

        // 12. Category-wise commission -----------------------------------------------------------------------
        $this->categoryWiseCommission();

        // 13. Payment claims (gateway idempotency) ---------------------------------------------------------------
        if (!Schema::hasTable('payment_claims')) {
            Schema::create('payment_claims', function (Blueprint $table) {
                $table->id();
                $table->string('gateway', 40);
                $table->string('reference', 190);
                $table->timestamp('created_at')->nullable();
                $table->unique(['gateway', 'reference']);
            });
        }

        // 15. The Firebase service account (private key) must not live in the settings table.
        if (Schema::hasTable('settings')) {
            DB::table('settings')->where('variable', 'jsonFile')->update(['value' => '']);
        }

        // 14. Email verification code expiry (security) --------------------------------------------------------
        if (Schema::hasTable('users') && !Schema::hasColumn('users', 'email_verification_sent_at')) {
            Schema::table('users', fn (Blueprint $t) => $t->timestamp('email_verification_sent_at')->nullable());
        }

        // 16. Panel text fixes in the stored language copies -------------------------------------------------------
        $this->panelTextFixes();

        // 17. Invoice & delivery receipt settings (admin defaults + per-seller copies) ---------------------------------
        $this->invoiceSettings();

        // 18. Self pickup SMS templates ------------------------------------------------------------------------------
        $this->selfPickupSmsTemplates();

        // 19. Seller category access (all / selected) + default for new sellers -------------------------------------
        $this->sellerCategoryAccess();

        // 20. Registration resubmission (can_resubmit, resubmitted_at, rejection history) ----------------------------
        $this->registrationResubmission();

        // 21. Panel language copies get the panel keys they are missing -----------------------------------------------
        $this->panelLanguageSync();

        // 23. Personal access clients must not carry client_credentials (user id = client id gets 401) ------------------
        $this->personalAccessClientsWithoutClientCredentials();

        // 22. Language seeder baseline (see LanguageSeeder) -----------------------------------------------------------
        // 20. Language seeder baseline (see LanguageSeeder) -----------------------------------------------------------
        if (Schema::hasTable('languages') && !Schema::hasColumn('languages', 'seeded_json')) {
            Schema::table('languages', fn (Blueprint $t) => $t->longText('seeded_json')->nullable());
        }

        // 24. Dashboard indexes ---------------------------------------------------------------------------------------
        $this->dashboardIndexes();

        // 25. Translation lookup indexes -----------------------------------------------------------------------------
        $this->lookupIndexes();

        // 26. One permission per report -------------------------------------------------------------------------------
        $this->reportPermissions();

        // 27. Login proof on by default -------------------------------------------------------------------------------
        $this->loginProofDefault();

        // 28. Seller ownership of brands / taxes, customer details switch --------------------------------------------
        $this->sellerOwnershipAndPrivacy();

        // 29. Google Play product id on subscription plans ------------------------------------------------------------
        $this->planAndroidProduct();

        // 30. POS registers, cash movements, returns, register setting; Seller roles and Seller users -----------------
        $this->posOperations();

        // 31. Tax on POS bills (per item and per bill) -----------------------------------------------------------------
        $this->posTax();

        // 32. POS retry key (client_ref, unique per store) --------------------------------------------------------------
        $this->posClientRef();

        // 33. Per-user notification read state (seller users) ---------------------------------------------------------
        $this->panelNotificationReads();

        // 30. One permission per report -------------------------------------------------------------------------------
        $this->reportPermissions();

        // 31. Login proof on by default -------------------------------------------------------------------------------
        $this->loginProofDefault();

        // 32. Seller ownership of brands / taxes, customer details switch --------------------------------------------
        $this->sellerOwnershipAndPrivacy();

        // 33. Google Play product id on subscription plans ------------------------------------------------------------
        $this->planAndroidProduct();

        // 34. Passport clients bound to their user table ----------------------------------------------------------------
        $this->bindPassportClientProviders();

        // 35. Who made a manual seller wallet entry ---------------------------------------------------------------------
        $this->sellerWalletActor();
    }

    /** 35. seller_wallet_transactions.admin_id (nullable): the panel login that made a manual entry. Safe to re-run. */
    private function sellerWalletActor(): void
    {
        if (Schema::hasTable('seller_wallet_transactions') && !Schema::hasColumn('seller_wallet_transactions', 'admin_id')) {
            Schema::table('seller_wallet_transactions', function (Blueprint $table) {
                $table->unsignedBigInteger('admin_id')->nullable();
            });
        }
    }

    /**
     * 34. Every personal access client gets its provider: the customers' client `users`, every other one `admin_users`.
     * A client without a provider (an install upgraded from an older Passport) lets a customer's token be read as the
     * panel account with the same id. Only empty providers are filled. Safe to re-run.
     */
    public function bindPassportClientProviders(): void
    {
        if (!Schema::hasTable('oauth_clients') || !Schema::hasColumn('oauth_clients', 'provider')) {
            return;
        }
        DB::table('oauth_clients')->whereNull('provider')->where('name', 'eMarket Customers')->update(['provider' => 'users']);
        DB::table('oauth_clients')->whereNull('provider')->where('name', '!=', 'eMarket Customers')->update(['provider' => 'admin_users']);
    }

    /** 33. panel_notification_reads: which login read which panel notification (seller users). Safe to re-run. */
    private function panelNotificationReads(): void
    {
        if (Schema::hasTable('panel_notification_reads')) {
            return;
        }
        Schema::create('panel_notification_reads', function (Blueprint $table) {
            $table->id();
            $table->uuid('notification_id');
            $table->unsignedBigInteger('admin_id');
            $table->timestamp('read_at')->nullable();
            $table->unique(['notification_id', 'admin_id'], 'panel_notification_reads_unique');
            $table->index('admin_id', 'panel_notification_reads_admin_idx');
        });
    }

    /** 32. pos_orders.client_ref + unique (store_id, client_ref): one bill per payment attempt. Safe to re-run. */
    private function posClientRef(): void
    {
        if (!Schema::hasTable('pos_orders')) {
            return;
        }
        if (!Schema::hasColumn('pos_orders', 'client_ref')) {
            Schema::table('pos_orders', fn (Blueprint $t) => $t->string('client_ref', 64)->nullable());
        }
        if (!Schema::hasIndex('pos_orders', 'pos_orders_store_client_ref_unique')) {
            Schema::table('pos_orders', fn (Blueprint $t) => $t->unique(['store_id', 'client_ref'], 'pos_orders_store_client_ref_unique'));
        }
    }

    /**
     * 31. Tax on POS bills: rate, amount and "included in price" per item, total tax per bill (bills made before this
     * step keep 0). Safe to re-run.
     */
    private function posTax(): void
    {
        if (Schema::hasTable('pos_order_items')) {
            $cols = [
                'tax_title' => fn (Blueprint $t) => $t->string('tax_title', 191)->nullable(),
                'tax_percentage' => fn (Blueprint $t) => $t->decimal('tax_percentage', 6, 2)->default(0),
                'tax_amount' => fn (Blueprint $t) => $t->decimal('tax_amount', 12, 2)->default(0),
                'tax_included' => fn (Blueprint $t) => $t->tinyInteger('tax_included')->default(0),
                // [{name, percentage, amount}] per tax part (e.g. CGST 2.5% + SGST 2.5%), for the invoice's tax summary
                'tax_breakdown' => fn (Blueprint $t) => $t->json('tax_breakdown')->nullable(),
            ];
            foreach ($cols as $column => $add) {
                if (!Schema::hasColumn('pos_order_items', $column)) {
                    Schema::table('pos_order_items', $add);
                }
            }
        }
        if (Schema::hasTable('pos_orders') && !Schema::hasColumn('pos_orders', 'tax_amount')) {
            Schema::table('pos_orders', fn (Blueprint $t) => $t->decimal('tax_amount', 12, 2)->default(0));
        }
    }

    /**
     * 30. POS operations (registers, cash in / out, returns with restock, who sold a POS bill in which session, the
     * register on / off setting), Seller roles and Seller users (roles.seller_id, admins.seller_id, seller_users, seller_*
     * permissions). Every table / column / index / permission row is added only when missing; the earlier draft's
     * pos_operators table and "POS Operator" role are removed. Safe to re-run.
     */
    public function posOperations(): void
    {
        // Seller roles (made by a seller for its users), seller users' logins and their profile rows.
        if (Schema::hasTable('roles') && !Schema::hasColumn('roles', 'seller_id')) {
            Schema::table('roles', fn (Blueprint $t) => $t->unsignedBigInteger('seller_id')->nullable()->index('roles_seller_id_idx'));
        }
        if (Schema::hasTable('admins') && !Schema::hasColumn('admins', 'seller_id')) {
            Schema::table('admins', fn (Blueprint $t) => $t->unsignedBigInteger('seller_id')->nullable()->index('admins_seller_id_idx'));
        }
        // Own profile picture of a panel login (Settings > Profile picture). Null = default panel logo.
        if (Schema::hasTable('admins') && !Schema::hasColumn('admins', 'profile_image')) {
            Schema::table('admins', fn (Blueprint $t) => $t->string('profile_image')->nullable());
        }
        if (Schema::hasTable('seller_staff') && !Schema::hasTable('seller_users')) {
            Schema::rename('seller_staff', 'seller_users'); // earlier draft name
        }
        if (!Schema::hasTable('seller_users')) {
            Schema::create('seller_users', function (Blueprint $t) {
                $t->id();
                $t->unsignedBigInteger('admin_id')->unique();
                $t->unsignedBigInteger('seller_id')->index();
                $t->string('name', 191);
                $t->string('mobile', 32)->nullable();
                $t->tinyInteger('status')->default(1);
                $t->timestamps();
            });
        }
        // Per-seller setting "Use open / close register (cash counter)", on by default.
        if (Schema::hasTable('sellers') && !Schema::hasColumn('sellers', 'pos_register_enabled')) {
            Schema::table('sellers', fn (Blueprint $t) => $t->tinyInteger('pos_register_enabled')->default(1));
        }
        $this->sellerPanelPermissions();
        // Earlier draft of this step (never released): cashier table and a fixed "POS Operator" role.
        Schema::dropIfExists('pos_operators');
        if (Schema::hasTable('roles') && Schema::hasTable('admins')) {
            $draftRole = DB::table('roles')->where('name', 'POS Operator')->whereNull('seller_id')->value('id');
            if ($draftRole && !DB::table('admins')->where('role_id', $draftRole)->exists()) {
                if (Schema::hasTable('role_has_permissions')) {
                    DB::table('role_has_permissions')->where('role_id', $draftRole)->delete();
                }
                DB::table('roles')->where('id', $draftRole)->delete();
            }
        }

        if (!Schema::hasTable('pos_registers')) {
            Schema::create('pos_registers', function (Blueprint $t) {
                $t->id();
                $t->unsignedBigInteger('seller_id');
                $t->unsignedBigInteger('admin_id');
                $t->timestamp('opened_at')->nullable();
                $t->decimal('opening_cash', 12, 2)->default(0);
                $t->string('opening_note', 500)->nullable();
                $t->timestamp('closed_at')->nullable();
                $t->unsignedBigInteger('closed_by')->nullable();
                $t->decimal('counted_cash', 12, 2)->nullable();
                $t->decimal('expected_cash', 12, 2)->nullable();
                $t->decimal('difference', 12, 2)->nullable();
                $t->string('closing_note', 500)->nullable();
                $t->timestamps();
                $t->index(['seller_id', 'admin_id', 'closed_at'], 'pos_registers_seller_admin_closed_idx');
            });
        }
        if (!Schema::hasTable('pos_cash_movements')) {
            Schema::create('pos_cash_movements', function (Blueprint $t) {
                $t->id();
                $t->unsignedBigInteger('pos_register_id')->index();
                $t->string('type', 8); // in | out
                $t->decimal('amount', 12, 2);
                $t->string('reason', 500)->nullable();
                $t->unsignedBigInteger('admin_id');
                $t->timestamps();
            });
        }
        if (!Schema::hasTable('pos_returns')) {
            Schema::create('pos_returns', function (Blueprint $t) {
                $t->id();
                $t->string('return_number', 32)->unique();
                $t->unsignedBigInteger('pos_order_id')->index();
                $t->unsignedBigInteger('seller_id');
                $t->unsignedBigInteger('admin_id');
                $t->unsignedBigInteger('pos_register_id')->nullable()->index();
                $t->decimal('refund_amount', 12, 2)->default(0);
                $t->string('refund_method', 8); // cash | card | upi
                $t->string('reason', 500)->nullable();
                $t->tinyInteger('restocked')->default(1);
                $t->timestamps();
                $t->index(['seller_id', 'created_at'], 'pos_returns_seller_created_idx');
            });
        }
        if (!Schema::hasTable('pos_return_items')) {
            Schema::create('pos_return_items', function (Blueprint $t) {
                $t->id();
                $t->unsignedBigInteger('pos_return_id')->index();
                $t->unsignedBigInteger('pos_order_item_id')->index();
                $t->unsignedBigInteger('product_id');
                $t->unsignedBigInteger('product_variant_id')->nullable();
                $t->integer('quantity');
                $t->decimal('unit_refund', 12, 2);
                $t->decimal('total_refund', 12, 2);
                $t->timestamps();
            });
        }
        if (Schema::hasTable('pos_orders')) {
            foreach (['pos_register_id', 'admin_id'] as $column) {
                if (!Schema::hasColumn('pos_orders', $column)) {
                    Schema::table('pos_orders', fn (Blueprint $t) => $t->unsignedBigInteger($column)->nullable()->index('pos_orders_' . $column . '_idx'));
                }
            }
            if (!Schema::hasIndex('pos_orders', 'pos_orders_store_created_idx') && Schema::hasColumns('pos_orders', ['store_id', 'created_at'])) {
                Schema::table('pos_orders', fn (Blueprint $t) => $t->index(['store_id', 'created_at'], 'pos_orders_store_created_idx'));
            }
        }
    }

    /**
     * 30. The seller_* permissions (App\Support\SellerUserAccess::NEW_PERMISSIONS) in their own category, granted to the
     * Seller role, so every seller menu item and operation can be put in a Seller role. Fresh installs: the permission
     * seeders add them (the categories do not exist yet when this runs). Safe to re-run.
     */
    private function sellerPanelPermissions(): void
    {
        if (!Schema::hasTable('permissions') || !Schema::hasTable('permission_categories') || !Schema::hasTable('role_has_permissions')
            || !DB::table('permission_categories')->exists()) {
            return;
        }
        $category = \App\Support\SellerUserAccess::CATEGORY;
        $categoryId = DB::table('permission_categories')->where('name', $category)->value('id')
            ?: DB::table('permission_categories')->insertGetId(['name' => $category, 'guard_name' => 'web', 'created_at' => now(), 'updated_at' => now()]);
        $sellerRole = DB::table('roles')->where('id', \App\Models\Role::$roleSeller)->value('id'); // the Seller role, whatever its name
        foreach (\App\Support\SellerUserAccess::NEW_PERMISSIONS as $name) {
            $id = DB::table('permissions')->where('name', $name)->value('id')
                ?: DB::table('permissions')->insertGetId(['name' => $name, 'guard_name' => 'web', 'category_id' => $categoryId, 'created_at' => now(), 'updated_at' => now()]);
            // Checked first: role_has_permissions may have no unique key on older installs.
            if ($sellerRole && !DB::table('role_has_permissions')->where(['permission_id' => $id, 'role_id' => $sellerRole])->exists()) {
                DB::table('role_has_permissions')->insert(['permission_id' => $id, 'role_id' => $sellerRole]);
            }
        }
        try {
            app('cache')->forget('spatie.permission.cache');
        } catch (\Throwable $e) {
        }
    }

    /** 33. subscription_plans.android_product_id (the Google Play subscription id, checked against the purchase). Safe to re-run. */
    public function planAndroidProduct(): void
    {
        if (Schema::hasTable('subscription_plans') && !Schema::hasColumn('subscription_plans', 'android_product_id')) {
            Schema::table('subscription_plans', fn (Blueprint $t) => $t->string('android_product_id')->nullable()->after('ios_product_id'));
        }
    }

    /** 25. Combined indexes for the per-language lookups every product / category list makes. */
    private const LOOKUP_INDEXES = [
        'product_translations' => [['product_translations_product_lang_idx', ['product_id', 'language_id']]],
        'category_translations' => [['category_translations_category_lang_idx', ['category_id', 'language_id']]],
        'attribute_translations' => [['attribute_translations_attribute_lang_idx', ['attribute_id', 'language_id']]],
        'seller_translations' => [['seller_translations_seller_lang_idx', ['seller_id', 'language_id']]],
        'brand_translations' => [['brand_translations_brand_lang_idx', ['brand_id', 'language_id']]],
        'tax_translations' => [['tax_translations_tax_lang_idx', ['tax_id', 'language_id']]],
        'country_translations' => [['country_translations_country_lang_idx', ['country_id', 'language_id']]],
        'orders' => [['orders_delivery_boy_status_idx', ['delivery_boy_id', 'active_status']]],
    ];

    /**
     * 25. Translation lookups filter on (owner id, language_id) but each table only had separate single-column
     * indexes; a delivery boy's open-order count filters on (delivery_boy_id, active_status). Added only when the
     * table and columns exist and the index is missing. Safe to re-run; schema only, no data changes.
     */
    public function lookupIndexes(): void
    {
        foreach (self::LOOKUP_INDEXES as $table => $list) {
            if (!Schema::hasTable($table)) {
                continue;
            }
            foreach ($list as [$name, $cols]) {
                if (Schema::hasIndex($table, $name) || !Schema::hasColumns($table, $cols)) {
                    continue;
                }
                Schema::table($table, fn (Blueprint $t) => $t->index($cols, $name));
            }
        }
    }

    /**
     * 28. brands.seller_id / taxes.seller_id, and customer_privacy = 1 for the sellers that exist now (once: a marker
     * setting stops a re-run from undoing an admin's later choice). Safe to re-run.
     */
    public function sellerOwnershipAndPrivacy(): void
    {
        foreach (['brands', 'taxes'] as $table) {
            if (Schema::hasTable($table) && !Schema::hasColumn($table, 'seller_id')) {
                Schema::table($table, fn (Blueprint $t) => $t->unsignedBigInteger('seller_id')->nullable()->index());
            }
        }
        if (Schema::hasTable('sellers') && Schema::hasColumn('sellers', 'customer_privacy') && Schema::hasTable('settings')
            && !DB::table('settings')->where('variable', 'seller_customer_privacy_migrated')->exists()) {
            DB::table('sellers')->update(['customer_privacy' => 1]);
            DB::table('settings')->insert(['variable' => 'seller_customer_privacy_migrated', 'value' => '1']);
        }
    }

    /**
     * 27. `require_login_proof` = 1 unless the owner already set it to 0. Safe to re-run.
     */
    public function loginProofDefault(): void
    {
        if (!Schema::hasTable('settings')) {
            return;
        }
        $row = DB::table('settings')->where('variable', 'require_login_proof')->first();
        if (!$row) {
            DB::table('settings')->insert(['variable' => 'require_login_proof', 'value' => '1']);
        } elseif (trim((string) $row->value) === '') {
            DB::table('settings')->where('variable', 'require_login_proof')->update(['value' => '1']);
        }
    }

    /**
     * 26. report_<type> permissions in the existing `report` category, granted to every role that holds sales_reports.
     * Safe to re-run.
     */
    public function reportPermissions(): void
    {
        if (!Schema::hasTable('permissions') || !Schema::hasTable('permission_categories') || !Schema::hasTable('role_has_permissions')) {
            return;
        }
        $categoryId = DB::table('permission_categories')->where('name', 'report')->value('id');
        if (!$categoryId) {
            return; // fresh install: PermissionSeeder creates them
        }
        $sourceId = DB::table('permissions')->where('name', 'sales_reports')->value('id');
        $roleIds = $sourceId ? DB::table('role_has_permissions')->where('permission_id', $sourceId)->pluck('role_id') : collect();
        foreach (['sales', 'orders', 'payment', 'products', 'category', 'inventory', 'customers', 'delivery', 'returns', 'promo', 'tax', 'tax_orders'] as $type) {
            $name = 'report_' . $type;
            $permissionId = DB::table('permissions')->where('name', $name)->value('id')
                ?: DB::table('permissions')->insertGetId(['name' => $name, 'guard_name' => 'web', 'category_id' => $categoryId, 'created_at' => now(), 'updated_at' => now()]);
            foreach ($roleIds as $roleId) {
                DB::table('role_has_permissions')->insertOrIgnore(['permission_id' => $permissionId, 'role_id' => $roleId]);
            }
        }
    }

    /**
     * 24. Indexes for GET /api/dashboard. Skipped when the table, columns or index already exist. Safe to re-run.
     */
    public function dashboardIndexes(): void
    {
        $indexes = [
            'orders' => [['orders_module_created_idx', ['module_id', 'created_at']], ['orders_module_status_created_idx', ['module_id', 'active_status', 'created_at']]],
            'order_items' => [['order_items_order_id_idx', ['order_id']], ['order_items_variant_idx', ['product_variant_id']], ['order_items_seller_idx', ['seller_id']]],
            'product_ratings' => [['product_ratings_product_created_idx', ['product_id', 'created_at']]],
            'user_tokens' => [['user_tokens_user_id_idx', ['user_id']]],
            'users' => [['users_status_created_idx', ['status', 'created_at']]],
        ];
        foreach ($indexes as $table => $list) {
            if (!Schema::hasTable($table)) {
                continue;
            }
            foreach ($list as [$name, $cols]) {
                if (Schema::hasIndex($table, $name) || !Schema::hasColumns($table, $cols)) {
                    continue;
                }
                Schema::table($table, fn (Blueprint $t) => $t->index($cols, $name));
            }
        }
    }

    /**
     * 23. Passport 13 refuses a token (401) when the token's user id equals the id of its OAuth client AND that client
     * has the client_credentials grant (Guards\TokenGuard::authenticateViaBearerToken). A personal access client only
     * issues personal tokens, so it must not carry client_credentials; when it does, the one user whose id equals the
     * client id (e.g. seller user 6 with client 6) gets 401 on every call right after login. Safe to re-run.
     */
    public function personalAccessClientsWithoutClientCredentials(): void
    {
        if (!Schema::hasTable('oauth_clients') || !Schema::hasColumn('oauth_clients', 'grant_types')) {
            return;
        }

        DB::table('oauth_clients')->orderBy('id')->each(function ($client) {
            $grants = json_decode((string) $client->grant_types, true);
            if (!is_array($grants) || !in_array('personal_access', $grants, true) || !in_array('client_credentials', $grants, true)) {
                return;
            }
            DB::table('oauth_clients')->where('id', $client->id)->update([
                'grant_types' => json_encode(array_values(array_diff($grants, ['client_credentials']))),
            ]);
        });
    }

    /**
     * 21. The panel reads its texts from the copies in languages.json_data (system_type 4). Keys added later (new
     * screens, messages) are missing in the stored English copy; adds them with the English text from panel.json.
     * Only English: other languages are translated by the admin. Never overwrites a stored text. Safe to re-run.
     */
    public function panelLanguageSync(): void
    {
        if (!Schema::hasTable('languages') || !Schema::hasColumn('languages', 'json_data') || !Schema::hasTable('supported_languages')) {
            return;
        }
        $englishFile = public_path('sample-file/panel.json');
        $english = is_file($englishFile) ? json_decode((string) file_get_contents($englishFile), true) : null;
        if (!is_array($english) || $english === []) {
            return;
        }
        $rows = DB::table('languages')
            ->join('supported_languages', 'supported_languages.id', '=', 'languages.supported_language_id')
            ->where('languages.system_type', 4)
            ->where('supported_languages.code', 'en')
            ->get(['languages.id', 'languages.json_data']);
        foreach ($rows as $row) {
            $stored = json_decode((string) $row->json_data, true);
            if (!is_array($stored)) {
                continue;
            }
            $missing = array_diff_key($english, $stored);
            if ($missing === []) {
                continue;
            }
            DB::table('languages')->where('id', $row->id)->update([
                'json_data' => json_encode($stored + $missing, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
            ]);
        }
    }

    /**
     * 20. A rejected seller / delivery boy request (status 2) can be corrected and sent again; "reject permanently" is
     * Blocked (status 4). can_resubmit mirrors it (1 / 0) for older clients. registration_rejections: one row per rejection (no field values, files or snapshots).
     * Existing rejected requests with a reason get history row #1 when they have none. Safe to run more than once.
     */
    public function registrationResubmission(): void
    {
        foreach (['sellers', 'delivery_boys'] as $table) {
            if (!Schema::hasTable($table)) {
                continue;
            }
            if (!Schema::hasColumn($table, 'can_resubmit')) {
                Schema::table($table, fn (Blueprint $t) => $t->boolean('can_resubmit')->default(true)->after('remark'));
            }
            if (!Schema::hasColumn($table, 'resubmitted_at')) {
                Schema::table($table, fn (Blueprint $t) => $t->timestamp('resubmitted_at')->nullable()->after('can_resubmit'));
            }
        }

        if (!Schema::hasTable('registration_rejections')) {
            Schema::create('registration_rejections', function (Blueprint $table) {
                $table->id();
                $table->string('subject_type', 20); // 'seller' | 'delivery_boy'
                $table->unsignedBigInteger('subject_id');
                $table->unsignedInteger('rejection_no')->default(1);
                $table->text('reason')->nullable();
                $table->boolean('permanent')->default(false);
                $table->unsignedBigInteger('rejected_by')->nullable();
                $table->timestamp('created_at')->nullable();
                $table->index(['subject_type', 'subject_id'], 'registration_rejections_subject_idx');
            });
        }

        // "Reject permanently" = Blocked (4): earlier permanent rejections (status 2 + can_resubmit 0) move there, and
        // can_resubmit follows the status (1 for Rejected, 0 for Blocked). Re-running changes nothing.
        foreach (['sellers', 'delivery_boys'] as $table) {
            if (!Schema::hasTable($table) || !Schema::hasColumn($table, 'can_resubmit')) {
                continue;
            }
            DB::table($table)->where('status', 2)->where('can_resubmit', 0)->update(['status' => 4]);
            DB::table($table)->where('status', 2)->where('can_resubmit', '!=', 1)->update(['can_resubmit' => 1]);
            DB::table($table)->where('status', 4)->where('can_resubmit', '!=', 0)->update(['can_resubmit' => 0]);
        }

        // Status 2 = Rejected for both sellers and delivery boys.
        foreach (['seller' => 'sellers', 'delivery_boy' => 'delivery_boys'] as $type => $table) {
            if (!Schema::hasTable($table)) {
                continue;
            }
            DB::table($table)->where('status', 2)->whereNotNull('remark')->where('remark', '!=', '')
                ->whereNotExists(function ($q) use ($type, $table) {
                    $q->select(DB::raw(1))->from('registration_rejections')
                        ->where('registration_rejections.subject_type', $type)
                        ->whereColumn('registration_rejections.subject_id', $table . '.id');
                })
                ->chunkById(500, function ($rows) use ($type) {
                    $insert = [];
                    foreach ($rows as $row) {
                        $insert[] = [
                            'subject_type' => $type, 'subject_id' => $row->id, 'rejection_no' => 1,
                            'reason' => $row->remark, 'permanent' => 0, 'rejected_by' => null,
                            'created_at' => $row->updated_at ?? now(),
                        ];
                    }
                    if ($insert) {
                        DB::table('registration_rejections')->insert($insert);
                    }
                });
        }
    }

    /**
     * 19. sellers.category_access ('selected' for every existing seller, so their lists stay as they are) and the
     * seller_default_category_access setting (inserted only when missing). Safe to run more than once.
     */
    public function sellerCategoryAccess(): void
    {
        if (Schema::hasTable('sellers') && !Schema::hasColumn('sellers', 'category_access')) {
            Schema::table('sellers', function (Blueprint $table) {
                $table->string('category_access', 20)->default('selected')->after('categories');
            });
        }
        if (Schema::hasTable('settings') && !DB::table('settings')->where('variable', 'seller_default_category_access')->exists()) {
            $row = ['variable' => 'seller_default_category_access', 'value' => 'all'];
            if (Schema::hasColumn('settings', 'created_at')) {
                $row += ['created_at' => now(), 'updated_at' => now()];
            }
            DB::table('settings')->insert($row);
        }
    }

    /**
     * 18. Self pickup orders reuse status ids 9 / 10 / 11 (Pending / Ready for Pickup / Picked Up); their SMS used the
     * return-request texts. Adds their own templates when missing (an edited template is never overwritten).
     */
    public function selfPickupSmsTemplates(): void
    {
        if (!Schema::hasTable('sms_templates')) {
            return;
        }
        $templates = [
            'customer_order_self_pickup_pending' => ['Your Order Is Confirmed - Order #{order.id}',
                'Dear [Customer Name], we have received your order [Order ID]. We will let you know as soon as it is ready for pickup. Thank you for shopping at [Store Name]!'],
            'customer_order_ready_for_pickup' => ['Your Order Is Ready for Pickup - Order #{order.id}',
                'Dear [Customer Name], your order [Order ID] is ready for pickup. Please collect it from the store. For help call [Support Contact]. Thank you for shopping at [Store Name]!'],
            'customer_order_picked_up' => ['Your Order Has Been Picked Up - Order #{order.id}',
                'Dear [Customer Name], your order [Order ID] has been picked up. We hope you enjoy your purchase. Thank you for shopping at [Store Name]!'],
        ];
        foreach ($templates as $type => [$title, $message]) {
            if (!DB::table('sms_templates')->where('type', $type)->exists()) {
                DB::table('sms_templates')->insert(['type' => $type, 'title' => $title, 'message' => $message, 'created_at' => now(), 'updated_at' => now()]);
            }
        }
    }

    /**
     * 17. Invoice & delivery receipt settings. Admin values: missing `settings` rows are inserted with their defaults
     * (existing rows are never changed). Sellers: seller_invoice_settings (one JSON copy per seller); each seller that
     * has no copy yet gets the current admin values. Safe to run more than once.
     */
    public function invoiceSettings(): void
    {
        if (Schema::hasTable('settings')) {
            // POS invoice / return receipt keys get no seeded admin rows (built-in defaults until the admin saves them;
            // rows the admin saved are kept on a re-run).
            $adminKeys = \App\Services\InvoiceSettingsService::adminKeys();
            $existing = DB::table('settings')->whereIn('variable', $adminKeys)->pluck('variable')->all();
            $rows = [];
            foreach (\App\Services\InvoiceSettingsService::DEFAULTS as $key => $default) {
                if (in_array($key, $adminKeys, true) && !in_array($key, $existing, true)) {
                    $rows[] = ['variable' => $key, 'value' => (string) $default];
                }
            }
            if ($rows) {
                if (Schema::hasColumn('settings', 'created_at')) {
                    $rows = array_map(fn ($r) => $r + ['created_at' => now(), 'updated_at' => now()], $rows);
                }
                DB::table('settings')->insert($rows);
            }
        }

        if (!Schema::hasTable('seller_invoice_settings')) {
            Schema::create('seller_invoice_settings', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('seller_id')->unique();
                $table->json('settings');
                $table->timestamps();
                $table->foreign('seller_id')->references('id')->on('sellers')->cascadeOnDelete();
            });
        }

        if (!Schema::hasTable('sellers')) {
            return;
        }
        $admin = [];
        foreach (\App\Services\InvoiceSettingsService::DEFAULTS as $key => $default) {
            if (str_starts_with($key, 'return_')) {
                continue; // return receipt keys a copy lacks follow its POS invoice values
            }
            $value = Schema::hasTable('settings')
                ? DB::table('settings')->where('variable', $key)->value('value') : null;
            $admin[$key] = $value === null ? $default : $value;
        }
        $json = json_encode($admin, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        DB::table('sellers')
            ->whereNotIn('id', DB::table('seller_invoice_settings')->select('seller_id'))
            ->orderBy('id')
            ->pluck('id')
            ->chunk(200)
            ->each(function ($ids) use ($json) {
                DB::table('seller_invoice_settings')->insert($ids->map(fn ($id) => [
                    'seller_id' => $id, 'settings' => $json, 'created_at' => now(), 'updated_at' => now(),
                ])->all());
            });

        // POS invoice: the seller's old "Thermal print settings" (sellers.thermal_paper_width / invoice_logo) move into
        // the seller's copy once. A copy that already has pos_paper_width is left alone, so a re-run changes nothing.
        $posDefaults = array_filter($admin, fn ($k) => str_starts_with($k, 'pos_'), ARRAY_FILTER_USE_KEY);
        $hasWidth = Schema::hasColumn('sellers', 'thermal_paper_width');
        $hasLogo = Schema::hasColumn('sellers', 'invoice_logo');
        foreach (DB::table('seller_invoice_settings')->orderBy('id')->get(['id', 'seller_id', 'settings']) as $row) {
            $copy = json_decode((string) $row->settings, true) ?: [];
            if (array_key_exists('pos_paper_width', $copy)) {
                // POS paper is now a size (roll, sheet or custom): set it from the moved width once.
                if (!array_key_exists('pos_paper_size', $copy)) {
                    $copy['pos_paper_size'] = \App\Services\InvoiceSettingsService::posPaperSize($copy);
                    DB::table('seller_invoice_settings')->where('id', $row->id)->update([
                        'settings' => json_encode($copy, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
                    ]);
                }
                continue;
            }
            $seller = DB::table('sellers')->where('id', $row->seller_id)->first();
            $pos = $posDefaults;
            if ($seller && $hasWidth && in_array((int) $seller->thermal_paper_width, \App\Services\InvoiceSettingsService::POS_WIDTHS, true)) {
                $pos['pos_paper_width'] = (int) $seller->thermal_paper_width;
            }
            $pos['pos_paper_size'] = \App\Services\InvoiceSettingsService::posPaperSize($pos);
            if ($seller && $hasLogo && trim((string) $seller->invoice_logo) !== '') {
                $pos['pos_logo'] = trim((string) $seller->invoice_logo);
            }
            DB::table('seller_invoice_settings')->where('id', $row->id)->update([
                'settings' => json_encode(array_merge($copy, $pos), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
                'updated_at' => now(),
            ]);
        }
    }

    /**
     * Panel text corrections key => [old English texts, new text]. A stored text is replaced only while it still equals
     * one of the old English texts, so translations and texts an admin changed are left alone.
     */
    private const PANEL_TEXT_FIXES = [
        // Form validation messages (21 Nov 2026)
        'you_wont_be_able_to_revert_this' => [['You Wont be able to revert this'], "You won't be able to revert this."],
        'discount_is_grater_than_minimun_order_amount' => [['Discount is grater than minimum order amount.'], 'Discount is greater than the minimum order amount.'],
        'you_can_not_enter_amount_greater_than_balance' => [['You Can not enter amount greater than balance.'], 'You cannot enter an amount greater than the balance.'],
        'eg_out_of_stock_and_etc' => [['e.g, Out of stock, and etc.'], 'e.g. Out of stock'],
        'invalid_schema_markup' => [['invalid_schema_markup'], 'Schema markup must be valid JSON-LD (a JSON object), e.g. {"@context": "https://schema.org", ...}.'],
        // Status badges, Product Order and product SEO (23 Nov 2026)
        'deactive' => [['Deactive'], 'Inactive'],
        'products_order_list' => [['Products Order List'], 'Product Order List'],
        'schema_markup' => [['Schema Merkup'], 'Schema Markup'],
        'select_a_categories_for_update_products_order_list' => [['Select a Categories for update products order list.'], 'Select a category to update its product order.'],
        // Settings help texts (23 Nov 2026, ADMIN-157, ADMIN-159)
        'product_will_be_add_incart_without_login' => [
            ['Product will be add in cart without login'],
            'Sends customers reminder notifications about products left in their cart (abandoned cart). Set the first delay, the interval and the stop time below.',
        ],
        'self_pickup_mode_description' => [
            ['Self Pickup Mode Description'],
            "Customers can collect their order at the seller's store instead of home delivery. Works with One Seller Cart and only for sellers who offer self pickup.",
        ],
        'seller_setting_desc' => [
            ['Seller cart rules, commission and self pickup.', 'One-seller cart, self pickup and seller commission.'],
            'One-seller cart and self pickup.',
        ],
    ];

    /** Policy page labels that lose a trailing " :" in every language. */
    private const PANEL_TEXT_NO_COLON = ['return_exchange_policy', 'shipping_policy', 'cancellation_policy', 'terms_conditions'];

    /**
     * 16. The panel reads its texts from `languages.json_data`, so corrected English texts are written there too:
     *  - PANEL_TEXT_FIXES, only where the stored text is still an old English one; invalid_schema_markup is added
     *    (in English) to the panel language copies that lack it;
     *  - the trailing colon of the policy labels is removed in every language.
     * Safe to run more than once.
     */
    private function panelTextFixes(): void
    {
        if (!Schema::hasTable('languages') || !Schema::hasColumn('languages', 'json_data')) {
            return;
        }
        foreach (DB::table('languages')->get(['id', 'json_data']) as $language) {
            $data = json_decode((string) $language->json_data, true);
            if (!is_array($data)) {
                continue;
            }
            $changed = false;
            foreach (self::PANEL_TEXT_FIXES as $key => [$olds, $new]) {
                if (!array_key_exists($key, $data)) {
                    // Missing key: only the new validation message is added, and only to panel copies (they have the
                    // neighbouring key).
                    if ($key === 'invalid_schema_markup' && array_key_exists('you_wont_be_able_to_revert_this', $data)) {
                        $data[$key] = $new;
                        $changed = true;
                    }
                    continue;
                }
                if (in_array(trim((string) $data[$key]), $olds, true)) {
                    $data[$key] = $new;
                    $changed = true;
                }
            }
            foreach (self::PANEL_TEXT_NO_COLON as $key) {
                if (isset($data[$key]) && is_string($data[$key])) {
                    $clean = preg_replace('/[\s:：]+$/u', '', $data[$key]);
                    if ($clean !== '' && $clean !== $data[$key]) {
                        $data[$key] = $clean;
                        $changed = true;
                    }
                }
            }
            if ($changed) {
                DB::table('languages')->where('id', $language->id)->update(['json_data' => json_encode($data, JSON_UNESCAPED_UNICODE)]);
            }
        }
    }

    /**
     * Category-wise commission, always a percent of the taxable value. commission_rules holds one rate per category
     * (seller_id NULL) or per seller x category deal; the rule applied is saved on the order item at checkout, so later
     * rate changes never alter a placed order. sellers.commission becomes decimal(5,2) so 2.5% is not rounded to 3%.
     * admin_commission_transactions gets a type (commission|reversal) so a return after payout adds a negative row.
     */
    private function categoryWiseCommission(): void
    {
        if (!Schema::hasTable('commission_rules')) {
            Schema::create('commission_rules', function (Blueprint $t) {
                $t->id();
                $t->unsignedBigInteger('category_id')->nullable();
                $t->unsignedBigInteger('seller_id')->nullable();
                $t->decimal('rate_percent', 5, 2)->default(0);
                $t->boolean('status')->default(true);
                $t->unsignedBigInteger('created_by')->nullable();
                $t->timestamps();
                $t->unique(['category_id', 'seller_id'], 'commission_rules_scope_unique');
                $t->index('category_id');
                $t->index('seller_id');
            });
        }

        if (Schema::hasTable('order_items')) {
            Schema::table('order_items', function (Blueprint $t) {
                if (!Schema::hasColumn('order_items', 'commission_rule_id')) {
                    $t->unsignedBigInteger('commission_rule_id')->nullable();
                }
                if (!Schema::hasColumn('order_items', 'commission_source')) {
                    $t->string('commission_source', 20)->nullable();              // seller_category|category|seller|global
                }
                if (!Schema::hasColumn('order_items', 'commission_category_id')) {
                    $t->unsignedBigInteger('commission_category_id')->nullable(); // category level whose rate matched
                }
                if (!Schema::hasColumn('order_items', 'commission_base')) {
                    $t->decimal('commission_base', 12, 2)->nullable();            // taxable value the % is applied to
                }
                if (!Schema::hasColumn('order_items', 'commission_amount')) {
                    $t->decimal('commission_amount', 12, 2)->nullable();          // rounded half-up at checkout
                }
            });
        }

        // The return window and the seller payout hold count from delivery, not from the order date.
        if (Schema::hasTable('order_items') && !Schema::hasColumn('order_items', 'delivered_at')) {
            Schema::table('order_items', fn (Blueprint $t) => $t->timestamp('delivered_at')->nullable());
            DB::statement(
                'UPDATE order_items oi SET oi.delivered_at = COALESCE(
                    (SELECT MAX(os.created_at) FROM order_statuses os
                      WHERE os.status = 6 AND (os.order_item_id = oi.id OR (os.order_item_id IS NULL AND os.order_id = oi.order_id))),
                    oi.updated_at, oi.created_at)
                 WHERE oi.active_status = 6 AND oi.delivered_at IS NULL'
            );
        }

        // How a seller is charged: 'seller' = one rate for every item (sellers.commission); 'category' = the seller's
        // own rate per category (commission_rules with this seller), falling back to the category rate, then
        // sellers.commission. Existing sellers keep behaving as before ('seller').
        if (Schema::hasTable('sellers') && !Schema::hasColumn('sellers', 'commission_type')) {
            Schema::table('sellers', fn (Blueprint $t) => $t->string('commission_type', 10)->default('seller'));
        }

        if (Schema::hasColumn('sellers', 'commission')) {
            DB::statement('ALTER TABLE sellers MODIFY commission DECIMAL(5,2) NOT NULL DEFAULT 0');
        }

        // Commission ledger: one 'commission' row per item plus at most one 'reversal' row (negative amount).
        if (Schema::hasTable('admin_commission_transactions') && !Schema::hasColumn('admin_commission_transactions', 'type')) {
            Schema::table('admin_commission_transactions', function (Blueprint $t) {
                $t->string('type', 12)->default('commission');
                $t->unsignedBigInteger('category_id')->nullable();   // category whose rate applied, for category reports
                $t->string('commission_source', 20)->nullable();
            });
            if (Schema::hasIndex('admin_commission_transactions', 'admin_commission_transactions_order_item_id_unique')) {
                Schema::table('admin_commission_transactions', fn (Blueprint $t) => $t->dropUnique('admin_commission_transactions_order_item_id_unique'));
            }
            Schema::table('admin_commission_transactions', fn (Blueprint $t) => $t->unique(['order_item_id', 'type'], 'admin_commission_item_type_unique'));
        }
        // Exact money types (double(8,2) caps a row at 999,999.99 and keeps float error).
        if (Schema::hasTable('admin_commission_transactions')) {
            DB::statement('ALTER TABLE admin_commission_transactions MODIFY amount DECIMAL(12,2) NOT NULL DEFAULT 0, MODIFY order_item_amount DECIMAL(12,2) NOT NULL DEFAULT 0, MODIFY seller_commission_percentage DECIMAL(5,2) NOT NULL DEFAULT 0');
        }
        if (Schema::hasTable('seller_wallet_transactions')) {
            DB::statement('ALTER TABLE seller_wallet_transactions MODIFY amount DECIMAL(12,2) NOT NULL DEFAULT 0');
        }
    }

    /**
     * Customer logins (`users` provider) call createToken(), which needs a Passport personal access client for that
     * provider. `passport:install` only creates the admin one, so without this customer login fails with "Personal
     * access client not found for 'users' user provider". Created only when missing.
     */
    private function customerPersonalAccessClient(): void
    {
        if (!Schema::hasTable('oauth_clients') || !Schema::hasColumn('oauth_clients', 'grant_types')) {
            return;
        }

        $repository = app(ClientRepository::class);

        try {
            $repository->personalAccessClient('users');
        } catch (\RuntimeException $e) {
            $repository->createPersonalAccessGrantClient('eMarket Customers', 'users');
        }
    }

    /**
     * order_items.commission_percentage. Existing rows are filled once: credited items get the % that was really applied
     * (admin_commission_transactions), every other item gets the seller's current rate. Only empty values are filled,
     * so a re-run changes nothing.
     */
    private function commissionSnapshot(): void
    {
        if (!Schema::hasTable('order_items')) {
            return;
        }
        if (!Schema::hasColumn('order_items', 'commission_percentage')) {
            Schema::table('order_items', fn (Blueprint $t) => $t->decimal('commission_percentage', 8, 2)->nullable());
        }

        if (Schema::hasTable('admin_commission_transactions')) {
            DB::statement(
                'UPDATE order_items oi
                 JOIN admin_commission_transactions act ON act.order_item_id = oi.id
                 SET oi.commission_percentage = act.seller_commission_percentage
                 WHERE oi.commission_percentage IS NULL'
            );
        }
        if (Schema::hasTable('sellers')) {
            DB::statement(
                'UPDATE order_items oi
                 JOIN sellers s ON s.id = oi.seller_id
                 SET oi.commission_percentage = COALESCE(s.commission, 0)
                 WHERE oi.commission_percentage IS NULL'
            );
        }
    }

    /**
     * The store-wide FSSAI licence image is gone from Store Settings and the customer API. Delete the setting, the
     * uploaded file(s) (this server and external storage, when configured) and their Media library rows.
     * File errors never stop the upgrade.
     */
    private function removeFssaiLicImage(): void
    {
        $files = [];
        if (Schema::hasTable('settings')) {
            $value = trim((string) DB::table('settings')->where('variable', 'fssai_lic_img')->value('value'));
            if ($value !== '' && !preg_match('#^https?://#i', $value)) {
                $files[] = ltrim($value, '/');
            }
            DB::table('settings')->where('variable', 'fssai_lic_img')->delete();
        }
        try {
            // Older uploads left behind in the folder go too.
            foreach (\App\Helpers\MediaStorage::local()->allFiles('fssai_lic_img') as $file) {
                $files[] = $file;
            }
        } catch (\Throwable $e) {
        }
        if (Schema::hasTable('media')) {
            DB::table('media')->where('sub_directory', 'like', 'fssai_lic_img%')->delete();
        }
        $files = array_values(array_unique($files));
        if ($files) {
            try {
                \App\Helpers\MediaStorage::delete($files);
            } catch (\Throwable $e) {
                \Illuminate\Support\Facades\Log::warning('version_4_0_4: could not delete FSSAI licence image files', ['error' => $e->getMessage()]);
            }
        }
        try {
            \App\Helpers\MediaStorage::local()->deleteDirectory('fssai_lic_img');
        } catch (\Throwable $e) {
        }
    }

    public function down(): void
    {
        // 35. Seller wallet actor
        if (Schema::hasTable('seller_wallet_transactions') && Schema::hasColumn('seller_wallet_transactions', 'admin_id')) {
            Schema::table('seller_wallet_transactions', fn (Blueprint $t) => $t->dropColumn('admin_id'));
        }

        // 33. Per-user notification read state
        if (Schema::hasColumn('admins', 'profile_image')) {
            Schema::table('admins', fn (Blueprint $t) => $t->dropColumn('profile_image'));
        }

        // 29. Per-user notification read state
        Schema::dropIfExists('panel_notification_reads');

        // 32. POS retry key
        if (Schema::hasTable('pos_orders')) {
            if (Schema::hasIndex('pos_orders', 'pos_orders_store_client_ref_unique')) {
                Schema::table('pos_orders', fn (Blueprint $t) => $t->dropUnique('pos_orders_store_client_ref_unique'));
            }
            if (Schema::hasColumn('pos_orders', 'client_ref')) {
                Schema::table('pos_orders', fn (Blueprint $t) => $t->dropColumn('client_ref'));
            }
        }

        // 31. Tax on POS bills
        if (Schema::hasTable('pos_order_items')) {
            foreach (['tax_title', 'tax_percentage', 'tax_amount', 'tax_included', 'tax_breakdown'] as $column) {
                if (Schema::hasColumn('pos_order_items', $column)) {
                    Schema::table('pos_order_items', fn (Blueprint $t) => $t->dropColumn($column));
                }
            }
        }
        if (Schema::hasTable('pos_orders') && Schema::hasColumn('pos_orders', 'tax_amount')) {
            Schema::table('pos_orders', fn (Blueprint $t) => $t->dropColumn('tax_amount'));
        }

        // 30. POS operations, Seller roles and Seller users. Seller users' logins and Seller roles are removed with their
        // columns (they cannot exist without them); the POS tables and the seller_* permissions go too.
        foreach (['pos_return_items', 'pos_returns', 'pos_cash_movements', 'pos_registers', 'pos_operators'] as $table) {
            Schema::dropIfExists($table);
        }
        if (Schema::hasTable('pos_orders')) {
            if (Schema::hasIndex('pos_orders', 'pos_orders_store_created_idx')) {
                Schema::table('pos_orders', fn (Blueprint $t) => $t->dropIndex('pos_orders_store_created_idx'));
            }
            foreach (['pos_register_id', 'admin_id'] as $column) {
                if (Schema::hasColumn('pos_orders', $column)) {
                    if (Schema::hasIndex('pos_orders', 'pos_orders_' . $column . '_idx')) {
                        Schema::table('pos_orders', fn (Blueprint $t) => $t->dropIndex('pos_orders_' . $column . '_idx'));
                    }
                    Schema::table('pos_orders', fn (Blueprint $t) => $t->dropColumn($column));
                }
            }
        }
        if (Schema::hasTable('admins') && Schema::hasColumn('admins', 'seller_id')) {
            $userIds = DB::table('admins')->whereNotNull('seller_id')->pluck('id')->all();
            if ($userIds && Schema::hasTable('oauth_access_tokens')) {
                DB::table('oauth_access_tokens')->whereIn('user_id', $userIds)->update(['revoked' => true]);
            }
            DB::table('admins')->whereNotNull('seller_id')->delete();
            if (Schema::hasIndex('admins', 'admins_seller_id_idx')) {
                Schema::table('admins', fn (Blueprint $t) => $t->dropIndex('admins_seller_id_idx'));
            }
            Schema::table('admins', fn (Blueprint $t) => $t->dropColumn('seller_id'));
        }
        Schema::dropIfExists('seller_users');
        Schema::dropIfExists('seller_staff');
        if (Schema::hasTable('permissions') && Schema::hasTable('permission_categories')) {
            $ids = DB::table('permissions')->whereIn('name', \App\Support\SellerUserAccess::NEW_PERMISSIONS)->pluck('id')->all();
            if ($ids) {
                foreach (['role_has_permissions', 'model_has_permissions'] as $pivot) {
                    if (Schema::hasTable($pivot)) {
                        DB::table($pivot)->whereIn('permission_id', $ids)->delete();
                    }
                }
                DB::table('permissions')->whereIn('id', $ids)->delete();
            }
            DB::table('permission_categories')->where('name', \App\Support\SellerUserAccess::CATEGORY)->delete();
        }
        if (Schema::hasTable('sellers') && Schema::hasColumn('sellers', 'pos_register_enabled')) {
            Schema::table('sellers', fn (Blueprint $t) => $t->dropColumn('pos_register_enabled'));
        }
        if (Schema::hasTable('roles') && Schema::hasColumn('roles', 'seller_id')) {
            $sellerRoles = DB::table('roles')->whereNotNull('seller_id')->pluck('id')->all();
            if ($sellerRoles && Schema::hasTable('role_has_permissions')) {
                DB::table('role_has_permissions')->whereIn('role_id', $sellerRoles)->delete();
            }
            DB::table('roles')->whereNotNull('seller_id')->delete();
            if (Schema::hasIndex('roles', 'roles_seller_id_idx')) {
                Schema::table('roles', fn (Blueprint $t) => $t->dropIndex('roles_seller_id_idx'));
            }
            Schema::table('roles', fn (Blueprint $t) => $t->dropColumn('seller_id'));
        }

        // 25. Lookup indexes
        foreach (self::LOOKUP_INDEXES as $table => $list) {
            foreach ($list as [$name]) {
                if (Schema::hasTable($table) && Schema::hasIndex($table, $name)) {
                    Schema::table($table, fn (Blueprint $t) => $t->dropIndex($name));
                }
            }
        }

        Schema::dropIfExists('seller_invoice_settings');
        if (Schema::hasTable('settings')) {
            DB::table('settings')->whereIn('variable', array_keys(\App\Services\InvoiceSettingsService::DEFAULTS))->delete();
        }
        Schema::dropIfExists('payment_claims');

        if (Schema::hasTable('languages') && Schema::hasColumn('languages', 'seeded_json')) {
            Schema::table('languages', fn (Blueprint $t) => $t->dropColumn('seeded_json'));
        }
        if (Schema::hasTable('users') && Schema::hasColumn('users', 'email_verification_sent_at')) {
            Schema::table('users', fn (Blueprint $t) => $t->dropColumn('email_verification_sent_at'));
        }
        if (Schema::hasTable('order_items')) {
            foreach (['commission_rule_id', 'commission_source', 'commission_category_id', 'commission_base', 'commission_amount', 'delivered_at'] as $column) {
                if (Schema::hasColumn('order_items', $column)) {
                    Schema::table('order_items', fn (Blueprint $t) => $t->dropColumn($column));
                }
            }
        }
        Schema::dropIfExists('commission_rules');
        if (Schema::hasTable('sellers') && Schema::hasColumn('sellers', 'commission_type')) {
            Schema::table('sellers', fn (Blueprint $t) => $t->dropColumn('commission_type'));
        }
        if (Schema::hasTable('admin_commission_transactions') && Schema::hasColumn('admin_commission_transactions', 'type')) {
            DB::table('admin_commission_transactions')->where('type', 'reversal')->delete();
            Schema::table('admin_commission_transactions', function (Blueprint $t) {
                $t->dropUnique('admin_commission_item_type_unique');
            });
            Schema::table('admin_commission_transactions', function (Blueprint $t) {
                $t->dropColumn(['type', 'category_id', 'commission_source']);
                $t->unique('order_item_id');
            });
        }
        if (Schema::hasTable('order_items') && Schema::hasColumn('order_items', 'commission_percentage')) {
            Schema::table('order_items', fn (Blueprint $t) => $t->dropColumn('commission_percentage'));
        }
        // The FSSAI image file cannot be brought back; only the soft-delete column is reverted.
        if (Schema::hasTable('delivery_boys') && Schema::hasColumn('delivery_boys', 'deleted_at')) {
            Schema::table('delivery_boys', fn (Blueprint $t) => $t->dropSoftDeletes());
        }
        foreach (['courier_name', 'tracking_number', 'tracking_url'] as $column) {
            if (Schema::hasTable('orders') && Schema::hasColumn('orders', $column)) {
                Schema::table('orders', fn (Blueprint $t) => $t->dropColumn($column));
            }
        }

        Schema::dropIfExists('promo_code_users');
        foreach (['is_hidden', 'applicable_type'] as $column) {
            if (Schema::hasTable('promo_codes') && Schema::hasColumn('promo_codes', $column)) {
                Schema::table('promo_codes', fn (Blueprint $t) => $t->dropColumn($column));
            }
        }

        // The legacy tables cannot be rebuilt from layouts; only the new tables are removed.
        Schema::dropIfExists('home_layout_templates');
        Schema::dropIfExists('page_layouts');
        Schema::dropIfExists('home_layouts');

        Schema::dropIfExists('tax_rule_components');
        Schema::dropIfExists('tax_rules');
        if (Schema::hasColumn('order_items', 'tax_breakdown')) {
            Schema::table('order_items', fn (Blueprint $t) => $t->dropColumn('tax_breakdown'));
        }
        Schema::table('taxes', function (Blueprint $table) {
            foreach (['code', 'description'] as $c) {
                if (Schema::hasColumn('taxes', $c)) {
                    $table->dropColumn($c);
                }
            }
        });
    }

    /** External parcel tracking: courier name, tracking number and link typed in on an order. */
    private function parcelTracking(): void
    {
        if (!Schema::hasTable('orders')) {
            return;
        }
        Schema::table('orders', function (Blueprint $table) {
            if (!Schema::hasColumn('orders', 'courier_name')) {
                $table->string('courier_name', 191)->nullable();
            }
            if (!Schema::hasColumn('orders', 'tracking_number')) {
                $table->string('tracking_number', 191)->nullable();
            }
            if (!Schema::hasColumn('orders', 'tracking_url')) {
                $table->string('tracking_url', 2048)->nullable();
            }
        });
    }

    /**
     * applicable_type: 'all' (every customer - the old behaviour) or 'specific' (only customers in
     * promo_code_users). is_hidden: 1 = not listed to customers, usable only by typing the code.
     */
    private function promoCodes(): void
    {
        if (!Schema::hasTable('promo_codes')) {
            return;
        }
        if (!Schema::hasColumn('promo_codes', 'applicable_type')) {
            Schema::table('promo_codes', function (Blueprint $table) {
                $table->enum('applicable_type', ['all', 'specific'])->default('all')->after('status');
            });
        }
        if (!Schema::hasColumn('promo_codes', 'is_hidden')) {
            Schema::table('promo_codes', function (Blueprint $table) {
                $table->boolean('is_hidden')->default(false)->after('applicable_type');
            });
        }
        if (Schema::hasTable('users') && !Schema::hasTable('promo_code_users')) {
            Schema::create('promo_code_users', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('promo_code_id');
                $table->unsignedBigInteger('user_id');
                $table->timestamps();

                $table->unique(['promo_code_id', 'user_id']);
                $table->index('user_id');
                $table->foreign('promo_code_id')->references('id')->on('promo_codes')->onDelete('cascade');
                $table->foreign('user_id')->references('id')->on('users')->onDelete('cascade');
            });
        }
    }

    /** Advanced tax: categories, rules, per-component order snapshot, and conversion of old taxes. */
    private function advancedTax(): void
    {
        Schema::table('taxes', function (Blueprint $table) {
            if (!Schema::hasColumn('taxes', 'code')) {
                $table->string('code', 100)->nullable()->after('title');
            }
            if (!Schema::hasColumn('taxes', 'description')) {
                $table->text('description')->nullable()->after('code');
            }
        });

        if (!Schema::hasTable('tax_rules')) {
            Schema::create('tax_rules', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('module_id')->default(1)->index();
                $table->unsignedBigInteger('tax_id')->index();
                $table->unsignedBigInteger('country_id')->index();
                $table->string('state', 191)->nullable();
                $table->enum('place_of_supply', ['any', 'same', 'different'])->default('any');
                $table->tinyInteger('status')->default(1);
                $table->timestamps();
            });
        }

        if (!Schema::hasTable('tax_rule_components')) {
            Schema::create('tax_rule_components', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('tax_rule_id')->index();
                $table->string('name', 191);
                $table->decimal('percentage', 8, 3)->default(0);
                $table->unsignedInteger('position')->default(0);
            });
        }

        if (!Schema::hasColumn('order_items', 'tax_breakdown')) {
            Schema::table('order_items', function (Blueprint $table) {
                $table->json('tax_breakdown')->nullable()->after('tax_percentage');
            });
        }

        // Existing taxes -> categories + one rule each.
        $dial = DB::table('settings')->where('variable', 'country_code')->value('value');
        $country = ($dial ? DB::table('countries')->where('dial_code', $dial)->first() : null)
            ?? DB::table('countries')->orderBy('id')->first();

        foreach (DB::table('taxes')->get() as $tax) {
            if (empty($tax->code)) {
                $base = strtoupper(trim(preg_replace('/[^A-Za-z0-9]+/', '_', (string) $tax->title), '_'));
                $code = ($base !== '' ? $base : 'TAX') . '_' . $tax->id;
                DB::table('taxes')->where('id', $tax->id)->update(['code' => $code]);
            }
            if (!$country || DB::table('tax_rules')->where('tax_id', $tax->id)->exists()) {
                continue;
            }
            $ruleId = DB::table('tax_rules')->insertGetId([
                'module_id'       => $tax->module_id ?? 1,
                'tax_id'          => $tax->id,
                'country_id'      => $country->id,
                'state'           => null,
                'place_of_supply' => 'any',
                'status'          => (int) $tax->status,
                'created_at'      => now(),
                'updated_at'      => now(),
            ]);
            DB::table('tax_rule_components')->insert([
                'tax_rule_id' => $ruleId,
                'name'        => (string) ($tax->title ?: 'Tax'),
                'percentage'  => (float) $tax->percentage,
                'position'    => 0,
            ]);
        }
    }

    /* ---------------------------------------------------------------------------------------- */

    /** Admin-panel language ids (the builder edits {langId: text} maps keyed by these). */
    private function languageIds(): array
    {
        if (!Schema::hasTable('languages')) {
            return ['4'];
        }
        $ids = DB::table('languages')->where('system_type', 4)->where('status', 1)->pluck('id')->map(fn($id) => (string) $id)->all();
        return $ids ?: ['4'];
    }

    private function defaultLanguageId(): string
    {
        if (!Schema::hasTable('languages')) {
            return '4';
        }
        $id = DB::table('languages')->where('system_type', 4)->where('is_default', 1)->value('id');
        return (string) ($id ?: '4');
    }

    private function setting(string $key, $default = null)
    {
        if (!Schema::hasTable('settings')) {
            return $default;
        }
        $value = DB::table('settings')->where('variable', $key)->value('value');
        return ($value === null || $value === '') ? $default : $value;
    }

    /**
     * The module's legacy home page as a layout config, or null when the module has no legacy content.
     * Order follows the apps: top -> slider -> below_slider -> categories -> below_category -> sellers
     * -> countries -> brands, each featured section followed by its "below_section" offer images.
     */
    private function legacyConfig(int $moduleId, array $languageIds, string $defaultLanguageId): ?array
    {
        $allSliders = Schema::hasTable('sliders')
            ? DB::table('sliders')->where('module_id', $moduleId)->orderByDesc('id')->get()
            : collect();
        $sliders = $allSliders->where('status', 1)->values();
        $inactiveSliders = $allSliders->where('status', '!=', 1)->values();
        $offers = Schema::hasTable('offers')
            ? DB::table('offers')->where('module_id', $moduleId)->orderByDesc('id')->get()
            : collect();
        $sections = Schema::hasTable('sections')
            ? DB::table('sections')->where('module_id', $moduleId)->orderBy('created_at')->orderBy('id')->get()
            : collect();

        if ($allSliders->isEmpty() && $offers->isEmpty() && $sections->isEmpty()) {
            return null;
        }

        $translations = Schema::hasTable('section_translations') && $sections->isNotEmpty()
            ? DB::table('section_translations')->whereIn('section_id', $sections->pluck('id'))->get()->groupBy('section_id')
            : collect();

        $offersAt = fn(string $position) => $offers->where('position', $position)->values();
        $sectionsAt = fn(string $position) => $sections->where('position', $position)->values();
        $t = fn(string $s) => LayoutFactory::text($s, $languageIds);

        $out = [];
        $pushOffers = function ($rows) use (&$out) {
            if ($rows->isNotEmpty()) {
                $out[] = $this->offerSection($rows);
            }
        };
        $pushSections = function ($rows) use (&$out, $offers, $translations, $defaultLanguageId) {
            foreach ($rows as $section) {
                foreach ($this->featuredSection($section, $translations->get($section->id, collect()), $defaultLanguageId) as $s) {
                    $out[] = $s;
                }
                $below = $offers->filter(fn($o) => $o->position === 'below_section' && (string) $o->section_position === (string) $section->id)->values();
                if ($below->isNotEmpty()) {
                    $out[] = $this->offerSection($below);
                }
            }
        };

        $pushOffers($offersAt('top'));
        $pushSections($sectionsAt('top'));

        if ($sliders->isNotEmpty()) {
            $items = $sliders->map(fn($s) => LayoutFactory::bannerItem(
                (string) $s->image,
                $this->redirectType($s->type),
                in_array($s->type, ['category', 'product'], true) ? $s->type_id : '',
                $s->type === 'slider_url' ? (string) ($s->slider_url ?? '') : ''
            ))->all();
            $out[] = LayoutFactory::section('banner_slider', ['carousel_style' => 'full_width'], $items, ['margin_top' => 8]);
        }

        $pushOffers($offersAt('below_slider'));
        $pushSections($sectionsAt('below_slider'));

        if ((int) $this->setting('is_category_section_in_homepage', 0) === 1) {
            $out[] = LayoutFactory::section('category_section', [
                'variant' => 'with_title', 'section_title' => $t('Shop by Category'),
                'limit' => (int) $this->setting('count_category_section_in_homepage', 9),
            ], [], ['layout' => 'grid']);
        }
        $pushOffers($offersAt('below_category'));
        $pushSections($sectionsAt('below_category'));

        if ((int) $this->setting('is_seller_section_in_homepage', 0) === 1) {
            $out[] = LayoutFactory::section('seller_section', [
                'variant' => 'with_title', 'section_title' => $t('Shop by Seller'),
                'limit' => (int) $this->setting('count_seller_section_in_homepage', 9),
            ]);
        }
        $pushSections($sectionsAt('below_shop_by_seller'));

        if ((int) $this->setting('is_country_section_in_homepage', 0) === 1) {
            $out[] = LayoutFactory::section('country_section', [
                'variant' => 'with_title', 'section_title' => $t('Shop by Country of Origin'),
                'limit' => (int) $this->setting('count_country_section_in_homepage', 9),
            ]);
        }
        $pushSections($sectionsAt('below_shop_by_country_of_origin'));

        if ((int) $this->setting('is_brand_section_in_homepage', 0) === 1) {
            $out[] = LayoutFactory::section('brand_section', [
                'variant' => 'with_title', 'section_title' => $t('Shop by Brands'),
                'limit' => (int) $this->setting('count_brand_section_in_homepage', 9),
            ]);
        }
        $pushSections($sectionsAt('custom_below_shop_by_brands'));

        // Sections or offers with a position the apps no longer know still keep their content.
        $known = ['top', 'below_slider', 'below_category', 'below_shop_by_seller', 'below_shop_by_country_of_origin', 'custom_below_shop_by_brands'];
        $pushSections($sections->whereNotIn('position', $known)->values());
        $pushOffers($offers->whereNotIn('position', ['top', 'below_slider', 'below_category', 'below_section'])->values());
        $pushOffers($offers->filter(fn($o) => $o->position === 'below_section' && !$sections->contains('id', (int) $o->section_position))->values());

        // Disabled sliders are kept (switched-off section) so nothing the admin uploaded is lost.
        if ($inactiveSliders->isNotEmpty()) {
            $items = $inactiveSliders->map(fn($s) => LayoutFactory::bannerItem(
                (string) $s->image,
                $this->redirectType($s->type),
                in_array($s->type, ['category', 'product'], true) ? $s->type_id : '',
                $s->type === 'slider_url' ? (string) ($s->slider_url ?? '') : ''
            ))->all();
            $section = LayoutFactory::section('banner_slider', ['carousel_style' => 'full_width'], $items);
            $section['active'] = false;
            $out[] = $section;
        }

        $config = LayoutFactory::emptyConfig();
        $config['sections'] = $out;
        return $config;
    }

    private function redirectType(?string $legacyType): string
    {
        return match ($legacyType) {
            'category' => 'category',
            'product' => 'product',
            'slider_url', 'offer_url', 'popup_url' => 'url',
            default => 'none',
        };
    }

    /** Offer images at one position: a full-width, one-column grid banner. */
    private function offerSection($offers): array
    {
        $items = $offers->map(fn($o) => LayoutFactory::bannerItem(
            (string) $o->image,
            $this->redirectType($o->type),
            in_array($o->type, ['category', 'product'], true) ? $o->type_id : '',
            $o->type === 'offer_url' ? (string) ($o->offer_url ?? '') : ''
        ))->all();

        return LayoutFactory::section('grid_banner', [
            'grid_layout_type' => 'grid',
            'grid_columns' => LayoutFactory::numMap(1, 1, 1),
            'tile_radius' => 8,
            'image_aspect' => ['app' => '2:1', 'tablet' => '3:1', 'web' => '4:1'],
        ], $items);
    }

    /**
     * A featured section -> product slider (preceded by its banner when style_4 used one).
     *
     * @return array[] sections
     */
    private function featuredSection(object $section, $translations, string $defaultLanguageId): array
    {
        $title = [$defaultLanguageId => (string) ($section->title ?? '')];
        $subtitle = [$defaultLanguageId => (string) ($section->short_description ?? '')];
        foreach ($translations as $tr) {
            if ((string) $tr->language_id === $defaultLanguageId) {
                // The base row is the default language; a translation row may be fresher.
                $title[$defaultLanguageId] = (string) ($tr->title ?: $title[$defaultLanguageId]);
                $subtitle[$defaultLanguageId] = (string) ($tr->short_description ?: $subtitle[$defaultLanguageId]);
                continue;
            }
            $title[(string) $tr->language_id] = (string) ($tr->title ?? '');
            $subtitle[(string) $tr->language_id] = (string) ($tr->short_description ?? '');
        }

        $categoryIds = $this->idList($section->category_ids);
        $productIds = $this->idList($section->product_ids);

        $source = match ($section->product_type) {
            'new_added_products' => 'new_arrivals',
            'products_on_sale' => 'discounted',
            'most_selling_products' => 'top_selling',
            'custom_products' => 'manual',
            'recently_visited_products' => 'recently_visited',
            default => 'all',
        };
        $config = [
            'legacy_section_id' => (int) $section->id,
            'variant' => 'with_title',
            'section_title' => $title,
            'section_subtitle' => $subtitle,
            'data_source' => $source,
            'limit' => 12,
            'manual_product_ids' => $source === 'manual' ? $productIds : [],
        ];
        if (!empty($categoryIds) && $source !== 'manual' && $source !== 'recently_visited') {
            if ($source === 'all') {
                $config['data_source'] = 'category';
                $config['slider_category_ids'] = $categoryIds;
            } else {
                $config['filter_type'] = 'category';
                $config['filter_mode'] = 'include';
                $config['filter_category_ids'] = $categoryIds;
            }
        }
        $bg = trim((string) ($section->background_color_for_light_theme ?? ''));
        if ($bg !== '' && strtoupper($bg) !== '#FFFFFF') {
            $config['variant'] = 'with_color';
            $config['background_color'] = $bg;
        }

        $style = $section->style_app ?: ($section->style_web ?: 'style_1');
        $layout = match ($style) {
            'style_2' => 'grid',
            'style_3' => 'list',
            default => 'horizontal',
        };

        $out = [];
        if ($style === 'style_4' && (!empty($section->banner_app) || !empty($section->banner_web))) {
            $out[] = LayoutFactory::section('title_image', ['image_aspect' => ['app' => '2:1', 'tablet' => '3:1', 'web' => '4:1']], [], [
                'image' => LayoutFactory::image((string) ($section->banner_app ?: $section->banner_web), (string) ($section->banner_web ?: $section->banner_app)),
                'margin_bottom' => 0,
            ]);
        }
        $out[] = LayoutFactory::section('product_slider', $config, [], ['layout' => $layout]);
        return $out;
    }

    /** JSON array or CSV of ids -> unique positive ints. */
    private function idList($raw): array
    {
        if ($raw === null || $raw === '') {
            return [];
        }
        $list = (is_string($raw) && str_starts_with(trim($raw), '[')) ? (json_decode($raw, true) ?: []) : explode(',', (string) $raw);
        return array_values(array_unique(array_filter(array_map('intval', $list), fn($id) => $id > 0)));
    }

    private function syncPermissions(): void
    {
        if (!Schema::hasTable('permissions') || !Schema::hasTable('permission_categories')) {
            return;
        }
        // Fresh install: categories are created by PermissionCategoriesSeeder after migrations.
        if (!DB::table('permission_categories')->exists()) {
            return;
        }

        $groups = [
            'home_builder' => ['from' => 'home_slider_image_list', 'names' => ['home_builder_list', 'home_builder_create', 'home_builder_update', 'home_builder_delete', 'home_builder_publish']],
            'page_builder' => ['from' => 'home_slider_image_list', 'names' => ['page_builder_list', 'page_builder_create', 'page_builder_update', 'page_builder_delete', 'page_builder_publish']],
        ];

        foreach ($groups as $category => $group) {
            $categoryId = DB::table('permission_categories')->where('name', $category)->value('id');
            if (!$categoryId) {
                $categoryId = DB::table('permission_categories')->insertGetId([
                    'name' => $category, 'guard_name' => 'web', 'created_at' => now(), 'updated_at' => now(),
                ]);
            }
            $sourceId = DB::table('permissions')->where('name', $group['from'])->value('id');
            $roleIds = ($sourceId && Schema::hasTable('role_has_permissions'))
                ? DB::table('role_has_permissions')->where('permission_id', $sourceId)->pluck('role_id')
                : collect();

            foreach ($group['names'] as $name) {
                $permissionId = DB::table('permissions')->where('name', $name)->value('id');
                if (!$permissionId) {
                    $permissionId = DB::table('permissions')->insertGetId([
                        'name' => $name, 'guard_name' => 'web', 'category_id' => $categoryId, 'created_at' => now(), 'updated_at' => now(),
                    ]);
                }
                foreach ($roleIds as $roleId) {
                    DB::table('role_has_permissions')->insertOrIgnore(['permission_id' => $permissionId, 'role_id' => $roleId]);
                }
            }
        }

        // Old permissions and their categories.
        $old = DB::table('permissions')->where(function ($q) {
            $q->where('name', 'like', 'home_slider_image_%')
              ->orWhere('name', 'like', 'new_offer_image_%')
              ->orWhere('name', 'like', 'featured_section_%');
        })->pluck('id');
        if ($old->isNotEmpty()) {
            if (Schema::hasTable('role_has_permissions')) {
                DB::table('role_has_permissions')->whereIn('permission_id', $old)->delete();
            }
            if (Schema::hasTable('model_has_permissions')) {
                DB::table('model_has_permissions')->whereIn('permission_id', $old)->delete();
            }
            DB::table('permissions')->whereIn('id', $old)->delete();
        }
        DB::table('permission_categories')->whereIn('name', ['home_slider_image', 'new_offer_image', 'featured_section'])
            ->whereNotExists(function ($q) {
                $q->select(DB::raw(1))->from('permissions')->whereColumn('permissions.category_id', 'permission_categories.id');
            })->delete();

        try {
            app('cache')->forget('spatie.permission.cache');
        } catch (\Throwable $e) {
        }
    }
};
