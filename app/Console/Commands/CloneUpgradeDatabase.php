<?php
namespace App\Console\Commands;
use App\Services\InstallationState;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Symfony\Component\Process\Process;

class CloneUpgradeDatabase extends Command
{
    protected $signature='polyversal:clone-upgrade-db {database : Existing empty destination database on the same PostgreSQL server}';
    protected $description='Clone the offline installation database without changing its source';
    public function handle(): int
    {
        $name=(string)$this->argument('database');
        if (!InstallationState::installed() || !$this->laravel->isDownForMaintenance() || !preg_match('/^[a-z][a-z0-9_]{0,62}$/D',$name)) {
            $this->error('An installed offline application and a valid empty destination database are required.'); return self::FAILURE;
        }
        $dump=null;
        try {
            $state=InstallationState::read();
            $db=$state['database'];
            if (realpath(config('polyversal.data_path'))!==realpath(base_path('data')) || realpath(storage_path())!==realpath(base_path('storage'))) throw new \RuntimeException('External persistent paths are not supported by this activation method.');
            if ($name===$db['database']) throw new \RuntimeException('Destination must differ from source.');
            $target=array_replace(config('database.connections.pgsql'),$db,['database'=>$name,'url'=>null]);
            config(['database.connections.upgrade_target'=>$target]);
            $dest=DB::connection('upgrade_target');
            // Refuse any existing user relations, not only the default search path.
            $count=$dest->selectOne("select count(*) as total from pg_class c join pg_namespace n on n.oid=c.relnamespace where n.nspname not in ('pg_catalog','information_schema') and n.nspname not like 'pg_toast%' and c.relkind in ('r','p','v','m','S','f')")->total;
            if ((int)$count!==0) throw new \RuntimeException('Destination is not empty.');
            $dump=tempnam(storage_path('framework'),'upgrade-');
            if ($dump===false) throw new \RuntimeException('Cannot create private dump.');
            chmod($dump,0600);
            $env=['PGPASSWORD'=>(string)$db['password']];
            $args=['--host',(string)$db['host'],'--port',(string)$db['port'],'--username',(string)$db['username'],'--no-password'];
            $p=new Process(array_merge(['pg_dump'],$args,['--format=custom','--file',$dump,'--dbname',(string)$db['database']]),null,$env);
            $p->setTimeout(3600)->mustRun();
            $p=new Process(array_merge(['pg_restore'],$args,['--single-transaction','--exit-on-error','--no-owner','--no-privileges','--dbname',$name,$dump]),null,$env);
            $p->setTimeout(3600)->mustRun();
            if (!$dest->table('users')->where('role','owner')->exists() || !$dest->table('settings')->where('key','site')->exists()) throw new \RuntimeException('Clone missing core records.');
            $this->info('Source preserved; database cloned into the separate destination.');
            return self::SUCCESS;
        } catch (\Throwable $e) {
            $this->error('Database clone failed. Source was not overwritten. Inspect destination and database tools.'); return self::FAILURE;
        } finally { if (is_string($dump)&&is_file($dump)) @unlink($dump); }
    }
}
