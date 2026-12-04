<?php
namespace App\Console\Commands;
use App\Services\InstallationState;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class RebindRestoredDatabase extends Command
{
    protected $signature = 'polyversal:rebind-restored {--database= : Restored database name} {--host= : Optional new host} {--port= : Optional new port} {--username= : Optional new database user} {--password-file= : Optional private file containing the new password} {--url= : HTTPS origin of restored copy}';
    protected $description = 'Rebind an offline restored copy to an already restored database (does not migrate or overwrite the database)';
    public function handle(): int
    {
        if (!InstallationState::installed() || !$this->laravel->isDownForMaintenance()) {
            $this->error('Run only on an installed, restored copy in maintenance mode, with workers stopped.'); return self::FAILURE;
        }
        try {
            $state=InstallationState::read();
            $db=$state['database'];
            $database=(string)$this->option('database');
            $url=(string)$this->option('url');
            $parts=parse_url($url);
            if ($database==='' || strlen($database)>100 || !is_array($parts) || ($parts['scheme']??'')!=='https' || empty($parts['host']) || isset($parts['user'],$parts['pass']) || isset($parts['user']) || isset($parts['pass']) || isset($parts['query']) || isset($parts['fragment']) || trim($parts['path']??'','/')!=='') throw new \RuntimeException('Invalid destination.');
            if ($database===$db['database'] && (!$this->option('host') || $this->option('host')===$db['host'])) throw new \RuntimeException('Use a different restored destination.');
            $db['database']=$database;
            foreach (['host','port','username'] as $field) {
                $value=$this->option($field);
                if ($value!==null) {
                    if ($value==='' || strlen((string)$value)>255 || ($field==='port' && (!ctype_digit((string)$value) || (int)$value<1 || (int)$value>65535))) throw new \RuntimeException('Invalid database option.');
                    $db[$field]=(string)$value;
                }
            }
            if ($file=$this->option('password-file')) {
                if (!is_file($file) || is_link($file) || (fileperms($file)&0077)!==0 || filesize($file)>4096) throw new \RuntimeException('Password file must be private.');
                $raw=file_get_contents($file);
                if ($raw===false) throw new \RuntimeException('Cannot read password file.');
                $db['password']=rtrim($raw,"\r\n");
            }
            $db['url']=null;
            config(['database.connections.pgsql'=>array_replace(config('database.connections.pgsql'),$db)]);
            DB::purge('pgsql');
            // Read-only confirmation. Never create, drop, modify or migrate the destination.
            $owners=DB::connection('pgsql')->table('users')->where('role','owner')->count();
            $site=DB::connection('pgsql')->table('settings')->where('key','site')->exists();
            if ($owners!==1 || !$site) throw new \RuntimeException('Destination does not look like a restored installation.');
            $state['database']=$db;
            $state['url']=rtrim($url,'/');
            InstallationState::write($state);
            $this->info('Restored copy rebound. Verify the full application before taking it out of maintenance mode.');
            return self::SUCCESS;
        } catch (\Throwable $e) {
            $this->error('Rebind failed. Check restored database, destination origin, permissions and credentials.'); return self::FAILURE;
        }
    }
}
