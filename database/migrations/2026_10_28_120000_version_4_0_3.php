    <?php

    use Illuminate\Database\Eloquent\Model;
    use Illuminate\Database\Migrations\Migration;
    use Illuminate\Database\Schema\Blueprint;
    use Illuminate\Support\Facades\DB;
    use Illuminate\Support\Facades\Hash;
    use Illuminate\Support\Facades\Log;
    use Illuminate\Support\Facades\Schema;
    use Laravel\Passport\Passport;

    return new class extends Migration
    {
        /**
         * Indexes for ID/reference columns that had no index (schema audit, 2026-10-28).
         *
         * Index only - no foreign keys: live data can hold orphan rows (soft-deleted orders/users)
         * and some columns differ in type from the key they point to, so an FK ALTER could fail.
         *
         * Deliberately NOT indexed: sellers.city_id (TEXT, holds several city ids), generic type_id columns,
         * polymorphic notifiable_id, fcm_id and other external lookup values (not queried), webp_migration_log.
         * orders.orders_id, order_items.orders_id, order_trackings.shipment_id, payments.itemid and
         * permissions1.category_id are indexed on request (audit), although the app does not query them.
         * transactions.txn_id / wallet_transactions.txn_id ARE indexed: addTransaction() looks rows up by txn_id.
         *
         * Safe to re-run: tables, columns or indexes that are missing / already present are skipped.
         *
         * Also in this version:
         *  - composite report indexes (orders list / Sales Reports did full scans of order_items, 15-25s);
         *  - Passport 13 oauth tables with integer client IDs on fresh installs (see createPassportTables());
         *  - Passport 13 oauth_clients schema upgrade (see migratePassportClients());
         *  - user-wise promo codes: promo_codes.applicable_type + promo_code_users (see addUserWisePromoCodes()).
         */
        private array $indexes = [
            'admin_commission_transactions' => ['order_id', 'seller_id'],
            'admin_tokens' => ['language_id', 'user_id'],
            'admins' => ['role_id'],
            'app_usages' => ['order_id'],
            'area' => ['city_id', 'pincode_id'],
            'attribute_translations' => ['attribute_id', 'language_id'],
            'attribute_values' => ['attribute_id'],
            'blog_category_translations' => ['blog_category_id', 'language_id'],
            'blog_tag' => ['language_id'],
            'blog_translations' => ['blog_id', 'language_id'],
            'blog_views' => ['blog_id'],
            'blogs' => ['category_id', 'module_id'],
            'brand_translations' => ['brand_id', 'language_id'],
            'brands' => ['module_id'],
            'cart_notifications' => ['cart_id', 'user_id'],
            'carts' => ['product_id', 'product_variant_id', 'user_id'],
            'categories' => ['module_id', 'parent_id'],
            'category_translations' => ['category_id', 'language_id'],
            'city_translations' => ['city_id', 'language_id'],
            'country_translations' => ['country_id', 'language_id'],
            'custom_field_translations' => ['custom_field_id', 'language_id'],
            'custom_fields' => ['module_id'],
            'delivery_boy_notifications' => ['delivery_boy_id', 'order_item_id'],
            'delivery_boy_salary' => ['delivery_boy_id'],
            'delivery_boy_transactions' => ['delivery_boy_id', 'order_id', 'user_id'],
            'delivery_boy_translations' => ['delivery_boy_id', 'language_id'],
            'delivery_boys' => ['admin_id', 'city_id', 'pincode_id'],
            'devices' => ['seller_id', 'user_id'],
            'faq_translations' => ['faq_id', 'language_id'],
            'faqs' => ['seller_id'],
            'favorites' => ['module_id', 'product_id', 'user_id'],
            'fund_transfers' => ['delivery_boy_id'],
            'invoice' => ['order_id', 'order_item_id'],
            'languages' => ['supported_language_id'],
            'live_tracking' => ['order_id'],
            'mail_settings' => ['order_status_id', 'user_id'],
            'media' => ['seller_id'],
            'module_translations' => ['language_id', 'module_id'],
            'notification_template_translations' => ['language_id', 'notification_template_id'],
            'offers' => ['module_id'],
            'order_bank_transfers' => ['order_id'],
            'order_items' => ['delivery_boy_id', 'orders_id', 'product_id', 'seller_id', 'user_id'],
            'order_prescription_items' => ['order_item_id', 'order_prescription_id'],
            'order_prescriptions' => ['order_id'],
            'order_statuses' => ['order_id', 'order_item_id'],
            'order_trackings' => ['courier_company_id', 'order_id', 'order_item_id', 'shipment_id'],
            'orders' => ['address_id', 'area_id', 'delivery_boy_id', 'module_id', 'orders_id', 'pincode_id', 'promo_code_id', 'subscription_id', 'transaction_id'],
            'payments' => ['itemid'],
            'payment_requests' => ['user_id'],
            'permissions' => ['category_id'],
            'permissions1' => ['category_id'],
            'pickup_locations' => ['module_id', 'seller_id'],
            'pos_additional_charges' => ['pos_order_id'],
            'pos_order_items' => ['pos_order_id', 'product_id', 'product_variant_id'],
            'pos_orders' => ['pos_user_id', 'store_id', 'user_id'],
            'product_images' => ['product_id', 'product_variant_id'],
            'product_ratings' => ['module_id', 'product_id', 'user_id'],
            'product_tag' => ['product_id', 'tag_id'],
            'product_translations' => ['language_id', 'product_id'],
            'product_variant_attribute_values' => ['attribute_value_id'],
            'product_variants' => ['attribute_value_id', 'stock_unit_id'],
            'products' => ['brand_id', 'category_id', 'seller_id', 'tax_id'],
            'promo_code_translations' => ['language_id', 'promo_code_id'],
            'promo_codes' => ['module_id'],
            'rating_images' => ['product_rating_id'],
            'recently_visited_products' => ['product_id', 'user_id'],
            'return_requests' => ['delivery_boy_id', 'order_id', 'order_item_id', 'product_variant_id', 'user_id'],
            'section_translations' => ['language_id', 'section_id'],
            'sections' => ['module_id'],
            'seller_commissions' => ['category_id', 'seller_id'],
            'seller_translations' => ['language_id', 'seller_id'],
            'seller_wallet_transactions' => ['order_id', 'order_item_id', 'seller_id'],
            'sellers' => ['admin_id', 'module_id', 'pincode_id'],
            'seo_setting_translations' => ['language_id', 'seo_setting_id'],
            'sliders' => ['module_id'],
            'sub_categories' => ['category_id'],
            'subscription_faq_translations' => ['language_id', 'subscription_faq_id'],
            'subscription_plan_translations' => ['language_id', 'subscription_plan_id'],
            'tax_translations' => ['language_id', 'tax_id'],
            'taxes' => ['module_id'],
            'time_slot_translations' => ['language_id', 'time_slot_id'],
            'transactions' => ['order_id', 'txn_id', 'user_id'],
            'user_addresses' => ['city_id'],
            'user_product_requests' => ['customer_id', 'module_id', 'product_id'],
            'user_subscriptions' => ['plan_id', 'user_id'],
            'user_tokens' => ['language_id', 'user_id'],
            'wallet_transactions' => ['order_id', 'order_item_id', 'txn_id', 'user_id'],
            // Vendor tables (Laravel / Passport / Spatie): indexes only, no behaviour change.
            'model_has_permissions' => ['model_id', 'permission_id'],
            'model_has_roles' => ['model_id', 'role_id'],
            'oauth_access_tokens' => ['client_id', 'user_id'],
            'oauth_auth_codes' => ['client_id', 'user_id'],
            'oauth_personal_access_clients' => ['client_id'],
            'oauth_refresh_tokens' => ['access_token_id'],
            'personal_access_tokens' => ['tokenable_id'],
            'role_has_permissions' => ['permission_id', 'role_id'],
            'sessions' => ['user_id'],
        ];

        /**
         * Composite / non-ID indexes for the orders list (doorstep/selfpickup) and Sales Reports.
         * Created with explicit names; skipped when the name already exists.
         */
        private array $reportIndexes = [
            'order_items' => [
                // EXISTS(order_id = x AND created_at BETWEEN ...), COUNT(*) per order, seller subqueries
                'order_items_order_id_created_at_index' => ['order_id', 'created_at'],
                'order_items_order_id_seller_id_index' => ['order_id', 'seller_id'],
                // Sales report date-range scan
                'order_items_created_at_index' => ['created_at'],
                'order_items_product_variant_id_index' => ['product_variant_id'],
            ],
            'orders' => [
                // WHERE order_type/module_id/deleted_at ORDER BY id DESC LIMIT n
                'orders_type_module_deleted_id_index' => ['order_type', 'module_id', 'deleted_at', 'id'],
                // Sales report filter on delivered / self-pickup picked
                'orders_active_status_index' => ['active_status'],
            ],
            'products' => [
                'products_module_id_index' => ['module_id'],
            ],
        ];

        public function up(): void
        {
            $this->addIdIndexes();
            $this->addReportIndexes();
            $this->createPassportTables();
            $this->migratePassportClients();
            $this->addUserWisePromoCodes();
        }

        public function down(): void
        {
            $this->dropUserWisePromoCodes();
            $this->restorePassportClients();
            $this->dropReportIndexes();
            $this->dropIdIndexes();
        }

        /**
         * applicable_type: 'all' (default - every customer, old behaviour) or 'specific' (only the
         * customers listed in promo_code_users). Existing rows stay 'all'. Safe to re-run.
         */
        private function addUserWisePromoCodes(): void
        {
            if (Schema::hasTable('promo_codes') && !Schema::hasColumn('promo_codes', 'applicable_type')) {
                Schema::table('promo_codes', function (Blueprint $table) {
                    $table->enum('applicable_type', ['all', 'specific'])->default('all')->after('status');
                });
            }

            if (Schema::hasTable('promo_codes') && Schema::hasTable('users') && !Schema::hasTable('promo_code_users')) {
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

        private function dropUserWisePromoCodes(): void
        {
            Schema::dropIfExists('promo_code_users');
            if (Schema::hasTable('promo_codes') && Schema::hasColumn('promo_codes', 'applicable_type')) {
                Schema::table('promo_codes', function (Blueprint $table) {
                    $table->dropColumn('applicable_type');
                });
            }
        }

        private function addIdIndexes(): void
        {
            foreach ($this->indexes as $table => $columns) {
                if (!Schema::hasTable($table)) {
                    continue;
                }
                foreach ($columns as $column) {
                    if (!Schema::hasColumn($table, $column) || $this->isIndexed($table, $column)) {
                        continue;
                    }
                    try {
                        Schema::table($table, function (Blueprint $t) use ($table, $column) {
                            $t->index($column, $this->indexName($table, $column));
                        });
                    } catch (\Throwable $e) {
                        // One bad table (e.g. unsupported column type) must not stop the rest.
                        Log::warning("version_4_0_3: skipped {$table}.{$column}: " . $e->getMessage());
                    }
                }
            }
        }

        private function dropIdIndexes(): void
        {
            foreach ($this->indexes as $table => $columns) {
                if (!Schema::hasTable($table)) {
                    continue;
                }
                foreach ($columns as $column) {
                    $name = $this->indexName($table, $column);
                    if (!empty(DB::select("SHOW INDEX FROM `{$table}` WHERE Key_name = ?", [$name]))) {
                        Schema::table($table, function (Blueprint $t) use ($name) {
                            $t->dropIndex($name);
                        });
                    }
                }
            }
        }

        /** True when the column already leads any index (single or composite, incl. primary key). */
        private function isIndexed(string $table, string $column): bool
        {
            return !empty(DB::select(
                "SHOW INDEX FROM `{$table}` WHERE Column_name = ? AND Seq_in_index = 1",
                [$column]
            ));
        }

        /** MySQL index names max out at 64 chars - fall back to a hash for the long ones. */
        private function indexName(string $table, string $column): string
        {
            $name = "{$table}_{$column}_index";

            return strlen($name) <= 64 ? $name : 'idx_' . substr(md5($name), 0, 24);
        }

        private function addReportIndexes(): void
        {
            foreach ($this->reportIndexes as $table => $indexes) {
                if (!Schema::hasTable($table)) {
                    continue;
                }
                foreach ($indexes as $name => $columns) {
                    if (!Schema::hasColumns($table, $columns) || $this->indexNameExists($table, $name)) {
                        continue;
                    }
                    Schema::table($table, function (Blueprint $t) use ($columns, $name) {
                        $t->index($columns, $name);
                    });
                }
            }
        }

        private function dropReportIndexes(): void
        {
            foreach ($this->reportIndexes as $table => $indexes) {
                if (!Schema::hasTable($table)) {
                    continue;
                }
                foreach (array_keys($indexes) as $name) {
                    if ($this->indexNameExists($table, $name)) {
                        Schema::table($table, function (Blueprint $t) use ($name) {
                            $t->dropIndex($name);
                        });
                    }
                }
            }
        }

        private function indexNameExists(string $table, string $name): bool
        {
            return !empty(DB::select("SHOW INDEX FROM `{$table}` WHERE Key_name = ?", [$name]));
        }

        /**
         * Passport 13: move oauth_clients to the new schema (owner morph, redirect_uris, grant_types) and hash the
         * client secrets, following Passport's UPGRADE.md. With integer client IDs Passport strongly recommends the
         * schema change (otherwise users whose ID equals a client ID get 401s), and it now always verifies hashed
         * secrets. Skips itself when the table is already on the new schema (fresh installs, re-runs).
         */
        private function migratePassportClients(): void
        {
            if (!Schema::hasTable('oauth_clients') || !Schema::hasColumn('oauth_clients', 'user_id')) {
                return;
            }

            Schema::table('oauth_clients', function (Blueprint $table) {
                $table->nullableMorphs('owner', after: 'user_id');

                $table->after('provider', function (Blueprint $table) {
                    $table->text('redirect_uris')->nullable();
                    $table->text('grant_types')->nullable();
                });
            });

            // Passport's Client model derives redirect_uris / grant_types from the old columns until they are set.
            foreach (Passport::client()->cursor() as $client) {
                Model::withoutTimestamps(fn () => $client->forceFill([
                    'owner_id' => $client->user_id,
                    'owner_type' => $client->user_id
                        ? config('auth.providers.' . ($client->provider ?: config('auth.guards.api.provider')) . '.model')
                        : null,
                    'redirect_uris' => $client->redirect_uris,
                    // Explicit grants: Passport 13 treats a token as a client token when its user id equals the
                    // client id and the client allows client_credentials (admin id 1 vs client id 1 = 401s).
                    'grant_types' => $client->personal_access_client
                        ? ['personal_access']
                        : ($client->password_client ? ['password', 'refresh_token'] : $client->grant_types),
                ])->save());
            }

            Schema::table('oauth_clients', function (Blueprint $table) {
                $table->dropColumn(['user_id', 'redirect', 'personal_access_client', 'password_client']);

                $table->text('redirect_uris')->nullable(false)->change();
                $table->text('grant_types')->nullable(false)->change();
            });

            // Secrets were stored in plain text by Passport 12; hash them once (skip any already hashed).
            DB::table('oauth_clients')->whereNotNull('secret')->orderBy('id')->each(function ($client) {
                if (password_get_info($client->secret)['algo'] === null) {
                    DB::table('oauth_clients')->where('id', $client->id)->update(['secret' => Hash::make($client->secret)]);
                }
            });
        }

        /**
         * Fresh installs: Passport 13 no longer loads its migrations - `passport:install` publishes them and runs them
         * itself, creating oauth_clients.id as a UUID. AppServiceProvider sets Passport::$clientUuids = false, so no ID
         * is ever generated and the install fails with "1364 Field 'id' doesn't have a default value".
         * Create the tables here with integer client IDs and mark Passport's own migrations as run, so the files that
         * `passport:install` publishes (same names) are skipped. Skipped when oauth_clients already exists (upgrades).
         */
        private function createPassportTables(): void
        {
            if (Schema::hasTable('oauth_clients')) {
                return;
            }

            Schema::create('oauth_clients', function (Blueprint $table) {
                $table->id();
                $table->nullableMorphs('owner');
                $table->string('name');
                $table->string('secret')->nullable();
                $table->string('provider')->nullable();
                $table->text('redirect_uris');
                $table->text('grant_types');
                $table->boolean('revoked');
                $table->timestamps();
            });

            if (!Schema::hasTable('oauth_auth_codes')) {
                Schema::create('oauth_auth_codes', function (Blueprint $table) {
                    $table->char('id', 80)->primary();
                    $table->foreignId('user_id')->index();
                    $table->unsignedBigInteger('client_id');
                    $table->text('scopes')->nullable();
                    $table->boolean('revoked');
                    $table->dateTime('expires_at')->nullable();
                });
            }

            if (!Schema::hasTable('oauth_access_tokens')) {
                Schema::create('oauth_access_tokens', function (Blueprint $table) {
                    $table->char('id', 80)->primary();
                    $table->foreignId('user_id')->nullable()->index();
                    $table->unsignedBigInteger('client_id');
                    $table->string('name')->nullable();
                    $table->text('scopes')->nullable();
                    $table->boolean('revoked');
                    $table->timestamps();
                    $table->dateTime('expires_at')->nullable();
                });
            }

            if (!Schema::hasTable('oauth_refresh_tokens')) {
                Schema::create('oauth_refresh_tokens', function (Blueprint $table) {
                    $table->char('id', 80)->primary();
                    $table->char('access_token_id', 80)->index();
                    $table->boolean('revoked');
                    $table->dateTime('expires_at')->nullable();
                });
            }

            if (!Schema::hasTable('oauth_device_codes')) {
                Schema::create('oauth_device_codes', function (Blueprint $table) {
                    $table->char('id', 80)->primary();
                    $table->foreignId('user_id')->nullable()->index();
                    $table->unsignedBigInteger('client_id')->index();
                    $table->char('user_code', 8)->unique();
                    $table->text('scopes');
                    $table->boolean('revoked');
                    $table->dateTime('user_approved_at')->nullable();
                    $table->dateTime('last_polled_at')->nullable();
                    $table->dateTime('expires_at')->nullable();
                });
            }

            $batch = (int) DB::table('migrations')->max('batch') + 1;
            foreach ([
                '2016_06_01_000001_create_oauth_auth_codes_table',
                '2016_06_01_000002_create_oauth_access_tokens_table',
                '2016_06_01_000003_create_oauth_refresh_tokens_table',
                '2016_06_01_000004_create_oauth_clients_table',
                '2024_06_01_000001_create_oauth_device_codes_table',
            ] as $migration) {
                if (!DB::table('migrations')->where('migration', $migration)->exists()) {
                    DB::table('migrations')->insert(['migration' => $migration, 'batch' => $batch]);
                }
            }
        }

        private function restorePassportClients(): void
        {
            // Hashed secrets cannot be restored; the columns and their values can.
            if (!Schema::hasTable('oauth_clients') || Schema::hasColumn('oauth_clients', 'user_id')) {
                return;
            }

            Schema::table('oauth_clients', function (Blueprint $table) {
                $table->unsignedBigInteger('user_id')->nullable()->index()->after('id');
                $table->text('redirect')->nullable()->after('secret');
                $table->boolean('personal_access_client')->default(false)->after('redirect');
                $table->boolean('password_client')->default(false)->after('personal_access_client');
            });

            DB::table('oauth_clients')->orderBy('id')->each(function ($client) {
                $grants = json_decode($client->grant_types ?? '[]', true) ?: [];
                $redirects = json_decode($client->redirect_uris ?? '[]', true) ?: [];
                DB::table('oauth_clients')->where('id', $client->id)->update([
                    'user_id' => $client->owner_id,
                    'redirect' => implode(',', $redirects),
                    'personal_access_client' => in_array('personal_access', $grants, true),
                    'password_client' => in_array('password', $grants, true),
                ]);
            });

            Schema::table('oauth_clients', function (Blueprint $table) {
                $table->dropMorphs('owner');
                $table->dropColumn(['redirect_uris', 'grant_types']);
            });
        }
    };
