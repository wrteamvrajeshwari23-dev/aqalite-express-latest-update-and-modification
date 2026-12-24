<?php
/*
* @author: Pietro Cinaglia
* https://github.com/pietrocinaglia
*/

namespace App\Http\Controllers;

use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Log;
use Artisan;
use Auth;

/**
 * The panel's system updater (Settings > System updater). Based on pcinaglia/laraupdater 1.0.3.4 (MIT), kept in the app
 * so that its install step can be fixed: an archive entry whose path leaves the application folder ("../x", an absolute
 * path) is refused instead of being written, and the update is started with POST (a GET could be fired by a link).
 */
class SystemUpdaterController extends Controller {
    private $tmp_backup_dir = null;
    private $response_html = '';

    /**
     * Who may check for and install an update: a platform admin login (never a seller, rider, seller staff or customer
     * session) that is the Super Admin or holds the `manage_system_updater` permission. This replaces the old list of
     * `admins.id` values [1, 2], which a customer session with the same id on the shared web guard could match.
     */
    private function checkPermission() {
        $user = Auth::user();
        if (!$user instanceof \App\Models\Admin || (int) ($user->status ?? 1) !== 1) {
            return false;
        }
        if ($user->isSellerUser()) {
            return false;
        }
        $roleId = (int) $user->role_id;
        if ($roleId === \App\Models\Role::$roleSuperAdmin) {
            return true;
        }
        if ($roleId !== \App\Models\Role::$roleAdmin) {
            return false;
        }
        return in_array('manage_system_updater', (array) ($user->allPermissions ?? []), true);
    }

    private function log($msg, $append_response=false, $type='info'){
        //Response HTML
        if($append_response)
            $this->response_html .= $msg . "<BR>";
        //Log
        $header = "LaraUpdater - ";
        if($type == 'info')
            Log::info($header . '[info]' . $msg);
        elseif($type == 'warn')
            Log::error($header . '[warn]' . $msg);
        elseif($type == 'err')
            Log::error($header . '[err]' . $msg);
        else
            return;
    }

    /*
    * Download and Install Update.
    */
    public function update()
    {
        $this->log( trans("laraupdater.SYSTEM_VERSION") . $this->readVersion(), true, 'info' );

        if( ! $this->checkPermission() ){
            $this->log( trans("laraupdater.PERMISSION_DENIED."), true, 'warn' );
            return;
        }

        $last_version_info = $this->getLastVersion();
        $last_version = null;

        // The archive name is a plain release file name: no path, no other extension (it is joined to a folder and a URL).
        if( !is_array($last_version_info) || !preg_match('/^[A-Za-z0-9._-]+\.zip$/', (string) ($last_version_info['archive'] ?? '')) || str_contains((string) $last_version_info['archive'], '..') ){
            $this->log( 'Update refused: invalid archive name', true, 'err' );
            return;
        }

        if ( $last_version_info['version'] <= $this->readVersion() ){
            $this->log( trans("laraupdater.ALREADY_UPDATED"), true, 'info' );
            return;
        }

        try{

            if( ($last_version = $this->download($last_version_info['archive'])) === false){
                return;
            }

            Artisan::call('down'); // Maintenance mode ON
            $this->log( trans("laraupdater.MAINTENANCE_MODE_ON"), true, 'info' );

            if( ($status = $this->install($last_version)) === false ){
                $this->log( trans("laraupdater.INSTALLATION_ERROR"), true, 'err' );
                $this->recovery(); // EM-143: put back the files already replaced from the backup
                Artisan::call('up'); // a failed install must not leave the site in maintenance mode
                $this->log( trans("laraupdater.MAINTENANCE_MODE_OFF"), true, 'info' );
                return;
            }
            $this->setCurrentVersion($last_version_info['version']); //update system version
            $this->log( trans("laraupdater.INSTALLATION_SUCCESS"), true, 'info' );

            $this->log( trans("laraupdater.SYSTEM_VERSION") . $this->readVersion(), true, 'info' );

            Artisan::call('up'); // Maintenance mode OFF
            $this->log( trans("laraupdater.MAINTENANCE_MODE_OFF"), true, 'info' );

        }catch (\Exception $e) {
            $this->log( trans("laraupdater.EXCEPTION") . '<small>' . $e->getMessage() . '</small>', true, 'err' );
            $this->recovery();
            try {
                Artisan::call('up'); // do not leave the site in maintenance mode after a failed update
            } catch (\Throwable $upError) {
                $this->log( 'Could not switch maintenance mode off: ' . $upError->getMessage(), false, 'err' );
            }
        }
    }

    private function install($archive)
    {
        try{
            $execute_commands = false;
            $update_script = base_path().'/'.config('laraupdater.tmp_folder_name').'/'.config('laraupdater.script_filename');

            // EM-143: check every entry name BEFORE anything is written, so an unsafe entry cannot leave a half-applied update.
            $scan = zip_open($archive);
            if (!is_resource($scan) && !is_object($scan)) {
                $this->log('Update archive refused: it cannot be opened', true, 'err');
                return false;
            }
            while ($scanItem = zip_read($scan)) {
                if ($this->unsafeArchivePath((string) zip_entry_name($scanItem))) {
                    $this->log('Update archive refused: unsafe path ' . zip_entry_name($scanItem), true, 'err');
                    zip_close($scan);
                    return false;
                }
            }
            zip_close($scan);

            $zipHandle = zip_open($archive);
            $archive = substr($archive,0, -4);

            $this->log( trans("laraupdater.CHANGELOG"), true, 'info' );

            while ($zip_item = zip_read($zipHandle) ){
                $filename = zip_entry_name($zip_item);
                // Refuse an entry that would be written outside the application folder.
                if ($this->unsafeArchivePath($filename)) {
                    $this->log('Update archive refused: unsafe path ' . $filename, true, 'err');
                    zip_close($zipHandle);
                    return false;
                }
                $dirname = dirname($filename);

                // Exclude files
                if(	substr($filename,-1,1) == '/' || dirname($filename) === $archive || substr($dirname,0,2) === '__') continue;
                if($dirname === '.' ) continue;

                if( substr($dirname,0, strlen($archive)) === $archive )
                    $dirname = substr($dirname, (strlen($dirname)-strlen($archive)-1)*(-1));

                $filename = $dirname.'/'.basename($filename); //set new purify path for current file

                if ( !is_dir(base_path().'/'.$dirname) ){ //Make NEW directory (if exist also in current version continue...)
                    File::makeDirectory(base_path().'/'.$dirname, $mode = 0755, true, true);
                    $this->log( trans("laraupdater.DIRECTORY_CREATED") . $dirname, true, 'info' );
                }

                if ( !is_dir(base_path().'/'.$filename) ){ //Overwrite a file with its last version
                    $contents = zip_entry_read($zip_item, zip_entry_filesize($zip_item));
                    $contents = str_replace("\r\n", "\n", $contents);

                    if ( strpos($filename, 'upgrade.php') !== false ) {
                        File::put($update_script, $contents);
                        $execute_commands = true;
                    }else {
                        if(File::exists(base_path().'/'.$filename)){
                            $this->log( trans("laraupdater.FILE_EXIST") . $filename, true, 'info' );
                            $this->backup($filename); //backup current version
                        }

                        $this->log( trans("laraupdater.FILE_COPIED") . $filename, true, 'info' );

                        File::put(base_path().'/'.$filename, $contents);
                        unset($contents);
                    }

                }
            }
            zip_close($zipHandle);
            echo '</ul>';

            if($execute_commands == true){
                require_once($update_script);
                // upgrade-VERSION.php contains the 'main()' method with a BOOL return to check its execution.
                main();
                unlink($update_script);
                $this->log( trans("laraupdater.EXECUTE_UPDATE_SCRIPT") . ' (\'upgrade.php\')', true, 'info' );
            }

            File::delete($archive);
            File::deleteDirectory($this->tmp_backup_dir);
            $this->log( trans("laraupdater.TEMP_CLEANED"), true, 'info' );

        }catch (\Exception $e) {
            $this->log( trans("laraupdater.EXCEPTION") . '<small>' . $e->getMessage() . '</small>', true, 'err' );
            return false;
        }

        return true;
    }

    /** An archive entry that would be written outside the application folder. */
    private function unsafeArchivePath(string $filename): bool
    {
        return (bool) (preg_match('#(^|[\\\\/])\.\.([\\\\/]|$)#', $filename) || str_starts_with($filename, '/') || str_starts_with($filename, '\\') || str_contains($filename, "\0") || preg_match('#^[A-Za-z]:#', $filename));
    }

    /*
    * Download Update from $update_baseurl to $tmp_folder_name (local folder).
    */
    private function download($filename) {
        $this->log( trans("laraupdater.DOWNLOADING"), true, 'info' );

        $tmp_folder_name = base_path().'/'.config('laraupdater.tmp_folder_name');

        if ( !is_dir($tmp_folder_name) )
            File::makeDirectory($tmp_folder_name, $mode = 0755, true, true);

        try{
            $local_file = $tmp_folder_name.'/'.$filename;
            $remote_file_url = config('laraupdater.update_baseurl').'/'.$filename;

            $update = file_get_contents($remote_file_url);
            file_put_contents($local_file, $update);

        }catch (\Exception $e) {
            $this->log( trans("laraupdater.DOWNLOADING_ERROR"), true, 'err' );
            $this->log( trans("laraupdater.EXCEPTION") . '<small>' . $e->getMessage() . '</small>', true, 'err' );
            return false;
        }

        $this->log( trans("laraupdater.DOWNLOADING_SUCCESS"), true, 'info' );
        return $local_file;
    }

    /*
    * Current version ('version.txt' in main folder)
    */
    public function getCurrentVersion() {
        // Same permission as the update itself: the installed version is not for every signed-in login.
        if( ! $this->checkPermission() ) {
            return '';
        }
        return $this->readVersion();
    }
    /** The installed version, for the updater's own use (the permission is checked by its callers). */
    private function readVersion() {
        // todo: env file version
        return File::get(base_path().'/version.txt');
    }
    private function setCurrentVersion($version) {
        // todo: env file version
        File::put(base_path().'/version.txt', $version);
    }

    /*
    * Check if a new Update exist.
    */
    public function check() {
        if( ! $this->checkPermission() ) {
            return '';
        }
        $last_version = $this->getLastVersion();
        if( version_compare($last_version['version'], $this->readVersion(), ">") ) {
            $last_version['description'] = $this->formatDescription((string) ($last_version['description'] ?? ''));
            return $last_version;
        }
        return '';
    }

    /**
     * The release notes for the panel. The description is plain text (one note per `+ [TAG] text` line, lines split by
     * <br/> or a line break): every line is stripped of markup and escaped here, and the markup added is only a line break
     * and, for the "[Important]" notes (any letter case), a red style, so notes never run together and nothing from the
     * release file can inject HTML.
     */
    private function formatDescription(string $description): string {
        $lines = [];
        foreach (preg_split('~<br\s*/?>|\R~i', $description) as $line) {
            $text = trim(strip_tags($line));
            if ($text === '') {
                continue;
            }
            $html = htmlspecialchars($text, ENT_QUOTES, 'UTF-8');
            if (preg_match('/^\+?\s*\[important\]/i', $text)) {
                $html = '<span style="color:var(--bs-danger, #dc3545);font-weight:600">' . $html . '</span>';
            }
            $lines[] = $html;
        }
        return implode('<br>', $lines);
    }

    private function getLastVersion() {
        $last_version = file_get_contents(config('laraupdater.update_baseurl').'/laraupdater.json');
        $last_version = json_decode($last_version, true);
        // $last_version : ['version' => $v, 'archive' => 'RELEASE-$v.zip', 'description' => 'plainText'];
        return $last_version;
    }

    /*
    * Backup files before performing the update.
    */
    private function backup($filename) {
        if( !isset($this->tmp_backup_dir) )
            $this->tmp_backup_dir = base_path().'/backup_'.date('Ymd');

        $backup_dir = $this->tmp_backup_dir;
        if ( !is_dir($backup_dir) )
            File::makeDirectory($backup_dir, $mode = 0755, true, true);

        if ( !is_dir($backup_dir.'/'.dirname($filename)) )
            File::makeDirectory($backup_dir.'/'.dirname($filename), $mode = 0755, true, true);

        File::copy(base_path().'/'.$filename, $backup_dir.'/'.$filename); //to backup folder
    }

    /*
    * Recovery system from the last backup.
    */
    private function recovery(){
        $this->log( trans("laraupdater.RECOVERY"), true, 'info' );

        if( !isset($this->tmp_backup_dir) ){
            $this->tmp_backup_dir = base_path().'/backup_'.date('Ymd');
 