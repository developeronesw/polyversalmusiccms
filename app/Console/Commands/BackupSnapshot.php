<?php
namespace App\Console\Commands;
use App\Services\InstallationState;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Symfony\Component\Process\Process;
use RuntimeException;

class BackupSnapshot extends Command
{
    protected $signature = 'polyversal:backup {--recipient= : GPG encryption recipient fingerprint} {--output= : Existing private directory outside the application root}';
    protected $description = 'Create an encrypted database and private-data snapshot while the site is in maintenance mode';

    public function handle(): int
    {
        if (!InstallationState::installed()) { $this->error('Install first.'); return self::FAILURE; }
        if (!$this->laravel->isDownForMaintenance()) { $this->error('Place site in maintenance mode and stop workers before taking a snapshot.'); return self::FAILURE; }
        $recipient=(string)$this->option('recipient');
        $output=realpath((string)$this->option('output'));
        $root=realpath(base_path());
        if (!preg_match('/^[a-fA-F0-9]{40,64}$/D',$recipient) || !$output || !is_dir($output) || !is_writable($output) || $output===$root || str_starts_with($output,$root.DIRECTORY_SEPARATOR)) {
            $this->error('Specify a valid GPG fingerprint and a writable private output directory outside the installation.'); return self::FAILURE;
        }
        $stage=$output.'/.polyversal-'.bin2hex(random_bytes(16));
        $destination=$output.'/polyversal-'.gmdate('Ymd-His').'-'.bin2hex(random_bytes(4)).'.tar.gpg';
        $old=umask(0077);
        try {
            if (!mkdir($stage,0700)) throw new RuntimeException('Cannot create stage');
            $db=config('database.connections.pgsql');
            $p=new Process(['pg_dump','--host',(string)$db['host'],'--port',(string)$db['port'],'--username',(string)$db['username'],'--format=custom','--no-password','--file',$stage.'/database.dump','--dbname',(string)$db['database']],null,['PGPASSWORD'=>(string)$db['password']]);
            $p->setTimeout(3600)->mustRun();
            $env=is_file(base_path('.env'))?base_path('.env'):base_path('data/.env');
            if (!is_file($env)) throw new RuntimeException('Missing active environment');
            if (!copy($env,$stage.'/active.env')) throw new RuntimeException('Cannot copy configuration');
            $data=realpath(config('polyversal.data_path'));
            $storage=realpath(storage_path());
            if (!$data||!$storage) throw new RuntimeException('Missing persistent storage');
            // Absolute paths are not stored. Include persistent media and documents, never vendor or source.
            $entries=['-C',$stage,'database.dump','active.env','-C',dirname($data),basename($data),'-C',dirname($storage),basename($storage)];
            $tar=new Process(array_merge(['tar','--exclude=storage/framework','--exclude=storage/logs','--exclude=data/setup-key.txt','--exclude=data/setup-key.hash','-cf',$stage.'/snapshot.tar'],$entries));
            $tar->setTimeout(3600)->mustRun();
            $gpg=new Process(['gpg','--batch','--yes','--encrypt','--recipient',$recipient,'--output',$destination.'.partial',$stage.'/snapshot.tar']);
            $gpg->setTimeout(3600)->mustRun();
            if (!rename($destination.'.partial',$destination)) throw new RuntimeException('Cannot finalize encrypted snapshot');
            chmod($destination,0600);
            $this->info('Encrypted snapshot written: '.$destination);
            return self::SUCCESS;
        } catch (\Throwable $e) {
            $this->error('Backup failed; no completed backup reported. Check server tools, disk space, database access and GPG key.');
            return self::FAILURE;
        } finally {
            foreach (['snapshot.tar','database.dump','active.env'] as $file) if (is_file($stage.'/'.$file)) @unlink($stage.'/'.$file);
            if (is_dir($stage)) @rmdir($stage);
            if (is_file($destination.'.partial')) @unlink($destination.'.partial');
            umask($old);
        }
    }
}
