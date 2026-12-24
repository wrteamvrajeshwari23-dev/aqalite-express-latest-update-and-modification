<?php

namespace App\Http\Controllers;

use App\Helpers\CommonHelper;
use App\Helpers\PermissionsChecker;
use App\Helpers\RequirementsChecker;
use App\Http\Controllers\API\StoreSettingsApiController;
use Brotzka\DotenvEditor\DotenvEditor;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Validator;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Exception;
use Composer\Factory;
use Composer\IO\NullIO;
use Composer\Json\JsonFile;
use Composer\Semver\Comparator;
class InstallController
{
    protected $requirements;
    protected $permissions;
    public function __construct(RequirementsChecker $requirements, PermissionsChecker $permissions)
    {
        $this->requirements = $requirements;
        $this->permissions = $permissions;
    }

    public function checkUpdates()
    {
        // Installer only: after install this would list packages and run a Composer lookup for each one for anybody.
        if (file_exists(storage_path('installed')) || $this->databaseAlreadyHasAdmins()) {
            return CommonHelper::responseError('application_is_already_installed');
        }
        try {
            $composerFile = base_path('composer.json');

            if (!file_exists($composerFile)) {
                throw new Exception('composer.json not found in the current directory.');
            }

            $composer = Factory::create(new NullIO(), $composerFile);

            $lockFile = new JsonFile(base_path('composer.lock'));
            $lockData = $lockFile->read();

            $outdatedPackages = [];

            foreach ($lockData['packages'] as $packageData) {
                $name = $packageData['name'];
                $version = $packageData['version'];

                $latestVersion = $composer->getRepositoryManager()->findPackage($name, '*');

                if ($latestVersion && Comparator::lessThan($version, $latestVersion->getVersion())) {
                    $outdatedPackages[] = [
                        'name' => $name,
                        'current_version' => $version,
                        'latest_version' => $latestVersion->getVersion(),
                    ];
                }
            }

            if (!empty($outdatedPackages)) {
                $message = "Outdated packages:\n";
                foreach ($outdatedPackages as $package) {
                    $message .= "{$package['name']} (current version: {$package['current_version']}, latest version: {$package['latest_version']})\n";
                }
            } else {
                $message = "All packages are up to date.\n";
            }

            return response($message, 200);
        } catch (Exception $e) {
            \Illuminate\Support\Facades\Log::error('Installer: ' . $e->getMessage());
            return response("Error: the step failed. See the application log for details.\n", 500);
        }
    }


    public function getRequirements(){

        // Installer only (server and path details); closed once the application is installed.
        if (file_exists(storage_path('installed')) || $this->databaseAlreadyHasAdmins()) {
            return CommonHelper::responseError('application_is_already_installed');
        }

        $phpSupportInfo = $this->requirements->checkPHPversion(
            config('installer.core.minPhpVersion')
        );

        $requirements = $this->requirements->check(
            config('installer.requirements')
        );

        $permissions = $this->permissions->check(
            config('installer.permissions')
        );

        $data = array();
        $data['phpSupportInfo'] = $phpSupportInfo;
        $data['requirements'] = $requirements;
        $data['permissions'] = $permissions;

        return CommonHelper::responseWithData($data);
    }

    /*Database*/
    public function checkDatabaseConnection($database_host, $database_port, $database_name, $database_username, $database_password){

        $connection  = 'mysql';

        $settings = config("database.connections.$connection");

        // Override only the connection: replacing the whole `database` config dropped keys such as
        // `database.migrations`, so migrate:fresh tried to create a migrations table named ''.
        config([
            'database.default' => $connection,
            "database.connections.$connection" => array_merge($settings, [
                'driver'   => $connection,
                'host'     => $database_host,
                'port'     => $database_port,
                'database' => $database_name,
                'username' => $database_username,
                'password' => $database_password,
            ]),
        ]);

        DB::purge();

        try {

            DB::connection()->getPdo();

            return true;

        } catch (\Exception $e) {

            $this->databaseError = $this->describeDatabaseError($e, $database_username, $database_name, $database_host);
            return false;
        }
    }

    /** Readable reason for the last failed connection check (shown in the installer). */
    protected $databaseError = null;

    private function describeDatabaseError(\Exception $e, $username, $database, $host)
    {
        $driverCode = ($e instanceof \PDOException && isset($e->errorInfo[1])) ? (int) $e->errorInfo[1] : null;
        if ($driverCode === null && preg_match('/\[(\d{4})\]/', $e->getMessage(), $m)) {
            $driverCode = (int) $m[1];
        }

        switch ($driverCode) {
            case 1045:
                return "Access denied for database user \"{$username}\". Check the database username and password.";
            case 1049:
                return "Database \"{$database}\" does not exist. Create it first or check the database name.";
            case 1044:
                return "User \"{$username}\" has no access to database \"{$database}\".";
            case 2002:
            case 2003:
            case 2005:
                return "Could not reach the MySQL server at \"{$host}\". Check the database host and port.";
            case 2006:
            case 2013:
                // Something answered on that port, but it is not MySQL (e.g. the web server port of phpMyAdmin).
                return "The server at \"{$host}\" on that port is not MySQL. Use the MySQL port (usually 3306), not the phpMyAdmin / web server port.";
        }

        // Strip driver prefixes: CommonHelper hides any message containing "SQLSTATE" behind "Something went wrong!".
        $reason = trim(preg_replace('/SQLSTATE\[[^\]]*\]\s*(\[\d+\]\s*)?|\s*\(Connection:.*$/s', '', $e->getMessage()));
        return "Could not connect to the database: " . ($reason !== '' ? $reason : 'unknown error') . ".";
    }

    /**
     * True when the database the application is configured with already holds a panel login. Without this, deleting (or
     * never having) `storage/installed` re-opened the installer on a live shop, and it truncates `admins`.
     */
    private function databaseAlreadyHasAdmins(): bool
    {
        try {
            return \Illuminate\Support\Facades\Schema::hasTable('admins') && \Illuminate\Support\Facades\DB::table('admins')->exists();
        } catch (\Throwable $e) {
            return false; // no connection yet: a fresh install
        }
    }

    public function setDatabase(Request $request){

        // Once installed, the installer endpoints must never run again (they truncate admins and rewrite .env).
        if (file_exists(storage_path('installed')) || $this->databaseAlreadyHasAdmins()) {
            return CommonHelper::responseError('application_is_already_installed');
        }

        $validator = Validator::make($request->all(),[
            // These values are written to .env: only characters that cannot add a line or a variable.
            'database_host'     => ['required', 'regex:/^[A-Za-z0-9._:\-]+$/'],
            'database_port'     => 'required|integer|between:1,65535',
            'database_name'     => ['required', 'regex:/^[A-Za-z0-9_$\-]+$/'],
            'database_username' => ['nullable', 'regex:/^[A-Za-z0-9_.@\-]+$/'],
            'database_password' => ['nullable', 'not_regex:/[\r\n\0"\']/'],
            'admin_email'       => 'required|email',
            'admin_password'    => 'required|min:6'
        ]);
        if ($validator->fails   ()) {
            return CommonHelper::responseError($validator->errors()->first());
        }

        // The domain must be registered (Purchase Code step) before the database is set up.
        $purchaseCode = $this->getVerifiedPurchaseCode();
        if ($purchaseCode === null) {
            return CommonHelper::responseError('please_verify_your_purchase_code_to_register_this_domain_first');
        }

        try {

            $database_host = $request->database_host;
            $database_port = $request->database_port;
            $database_name = $request->database_name;
            $database_username = $request->database_username;
            $database_password = $request->database_password;

            $admin_email = $request->admin_email;
            $admin_password = $request->admin_password;

            if (! $this->checkDatabaseConnection($database_host, $database_port, $database_name, $database_username, $database_password) ) {
                return CommonHelper::responseError($this->databaseError ?? "Could not connect to the database. Maybe your Database is not available.");
            }

            try {

                // The connection check above already points the runtime DB config at the new database,
                // so .env is written only once everything succeeded (see below). Writing it first made
                // `php artisan serve` restart and kill this request half-way through the install.
                if (env('INSTALL_MODE') === 'server') {
                    Artisan::call('config:clear');
                    // --force: the app runs as APP_ENV=production, where these commands otherwise ask
                    // for confirmation and, called from a web request, silently do nothing.
                    $this->runInstallCommand('migrate:fresh', ['--force' => true]);
                    $this->runInstallCommand('db:seed', ['--force' => true]);
                    $this->runInstallCommand('migrate', ['--path' => 'vendor/laravel/passport/database/migrations', '--force' => true]);
                    Artisan::call('passport:install');
                    // passport:install only creates a personal access client for the default (admin)
                    // provider; customers log in through the `users` provider and need their own,
                    // otherwise every customer login fails with "Personal access client not found".
                    Artisan::call('passport:client', ['--personal' => true, '--provider' => 'users', '--name' => 'eMarket Customers', '--no-interaction' => true]);
                    Artisan::call('storage:link');
                }

                foreach (['admins', 'settings', 'oauth_clients'] as $table) {
                    if (! \Illuminate\Support\Facades\Schema::hasTable($table)) {
                        return CommonHelper::responseError("Installation failed: table \"{$table}\" was not created. Check storage/logs/laravel.log.");
                    }
                }

                \App\Models\Admin::truncate();
                $superAdmin = \App\Models\Admin::create([
                    'username' => 'superadmin',
                    'email' => $admin_email,
                    'password' => bcrypt($admin_password),
                    'role_id' => 1,
                    'created_by' => 1,
                ]);
                $superAdmin->assignRole('Super Admin');

                // Tables exist now: persist the purchase code verified in the previous step.
                \App\Models\Setting::updateOrCreate(
                    ['variable' => 'purchase_code'],
                    ['value' => $purchaseCode]
                );
                @unlink($this->verifiedPurchaseCodeFile());

                // Mark as installed only after the admin account exists.
                $installedLogFile = storage_path('installed');
                $dateStamp = date('Y/m/d h:i:sa');
                if (! file_exists($installedLogFile)) {
                    $message = "eMarket Installer successfully Installed on ".$dateStamp."\n";
                    file_put_contents($installedLogFile, $message);
                } else {
                    $message = "eMarket Installer successfully UPDATED on ".$dateStamp;
                    file_put_contents($installedLogFile, $message.PHP_EOL, FILE_APPEND | LOCK_EX);
                }

                (new DotenvEditor())->changeEnv([
                    'DB_HOST'     => $database_host,
                    'DB_PORT'     => $database_port,
                    'DB_DATABASE' => $database_name,
                    'DB_USERNAME' => $database_username,
                    'DB_PASSWORD' => $database_password,
                    'APP_URL'     => env('APP_URL') ?: url('/'),
                    'APP_ENV'     => 'production',
                ]);

                return CommonHelper::responseSuccess('database');

            } catch (\Exception $e) {
                \Illuminate\Support\Facades\Log::error('Installer: ' . $e->getMessage());
                return CommonHelper::responseError('something_went_wrong_see_the_application_log_for_details');
            }

        } catch (\Exception $e) {
            \Illuminate\Support\Facades\Log::error('Installer: ' . $e->getMessage());
            return CommonHelper::responseError('something_went_wrong_see_the_application_log_for_details');
        }

    }

    public function checkPurchaseCode(Request $request){

        // Once installed, the installer endpoints must never run again (they truncate admins and rewrite .env).
        if (file_exists(storage_path('installed')) || $this->databaseAlreadyHasAdmins()) {
            return CommonHelper::responseError('application_is_already_installed');
        }

        $validator = Validator::make($request->all(),[
            'purchase_code'     => 'required',
        ]);
        if ($validator->fails()) {
            return CommonHelper::responseError($validator->errors()->first());
        }

        // Runs before the Database step, so nothing here may touch the database.
        try {
            $code = trim($request->purchase_code);
            // Domain is taken from the browser's URL; fall back to the request URL if it is missing or malformed.
            $domain = rtrim((string) $request->input('domain', ''), '/');
            $scheme = strtolower((string) parse_url($domain, PHP_URL_SCHEME));
            if (!filter_var($domain, FILTER_VALIDATE_URL) || !in_array($scheme, ['http', 'https'], true)
                || parse_url($domain, PHP_URL_QUERY) !== null || parse_url($domain, PHP_URL_FRAGMENT) !== null) {
                $domain = url('/');
            }

            // Register this domain as the app URL so the validator and the app agree on it.
            // Only write when it changed: rewriting .env restarts `php artisan serve` mid-request.
            if (env('APP_URL') !== $domain) {
                (new DotenvEditor())->changeEnv(['APP_URL' => $domain]);
            }

            $path = 'https://validator.wrteam.in/egrocer_validator?purchase_code=' . urlencode($code) . '&domain_url=' . urlencode($domain);
            $response = @file_get_contents($path);
            if ($response === false) {
                return CommonHelper::responseError('could_not_reach_the_purchase_code_validator_please_check_your_internet_connectio');
            }

            $data = json_decode($response, true);
            if (!isset($data['error']) || $data['error'] != false) {
                @unlink($this->verifiedPurchaseCodeFile());
                return CommonHelper::responseError($data['message'] ?? "Invalid code supplied!");
            }

            // Kept outside the web root until the Database step can save it to settings.
            file_put_contents($this->verifiedPurchaseCodeFile(), $code, LOCK_EX);

            return CommonHelper::responseSuccess('valid');
        } catch (\Exception $e) {
            \Illuminate\Support\Facades\Log::error('Installer: ' . $e->getMessage());
            return CommonHelper::responseError('something_went_wrong_see_the_application_log_for_details');
        }
    }

    /** Runs an artisan command and throws (with its output logged) if it reports failure. */
    private function runInstallCommand($command, array $parameters = [])
    {
        $exitCode = Artisan::call($command, $parameters);
        if ($exitCode !== 0) {
            \Illuminate\Support\Facades\Log::error("Installer: `{$command}` failed", ['output' => Artisan::output()]);
            throw new Exception("Installation step \"{$command}\" failed. Check storage/logs/laravel.log.");
        }
    }

    private function verifiedPurchaseCodeFile()
    {
        return storage_path('app/install_purchase_code');
    }

    private function getVerifiedPurchaseCode()
    {
        $file = $this->verifiedPurchaseCodeFile();
        $code = is_file($file) ? trim((string) file_get_contents($file)) : '';
        return $code === '' ? null : $code;
    }

}
