<?php
namespace App\Http\Controllers;
use App\Models\Setting;
use App\Models\User;
use App\Services\InstallationState;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Mail;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
class SetupController
{
    public function show()
    {
        abort_if(InstallationState::installed(),404);
        return Inertia::render('Setup',['ready'=>is_file(InstallationState::path('setup-key.hash')) && is_writable(config('polyversal.data_path')), 'requirements'=>[
            'PHP 8.3+'=>PHP_VERSION_ID>=80300, 'Private data writable'=>is_writable(config('polyversal.data_path')), 'Storage writable'=>is_writable(storage_path()), 'FFmpeg available'=>self::executable('ffmpeg'), 'FFprobe available'=>self::executable('ffprobe'), 'Redis extension'=>extension_loaded('redis'), 'PostgreSQL driver'=>extension_loaded('pdo_pgsql'), 'OpenSSL'=>extension_loaded('openssl'), 'Fileinfo'=>extension_loaded('fileinfo'),
        ]]);
    }
    private static function executable(string $name): bool
    {
        foreach (explode(PATH_SEPARATOR,(string)getenv('PATH')) as $dir) if ($dir!=='' && is_executable($dir.'/'.$name)) return true;
        return false;
    }
    public function install(Request $request)
    {
        abort_if(InstallationState::installed(),404);
        if (!InstallationState::verifyKey((string)$request->input('setup_key',''))) throw ValidationException::withMessages(['setup_key'=>'Invalid or unavailable installation key.']);
        $v = $request->validate([
            'setup_key'=>'required|string|max:128','site_name'=>'required|string|max:120','site_url'=>'required|url:https|max:255','timezone'=>'required|timezone','currency'=>'required|in:USD,CAD,GBP,EUR',
            'name'=>'required|string|max:120','username'=>'required|alpha_dash|min:3|max:40','email'=>'required|email|max:254','password'=>'required|string|min:14|max:128|confirmed',
            'db_host'=>'required|string|max:255','db_port'=>'required|integer|min:1|max:65535','db_name'=>'required|string|max:100','db_user'=>'required|string|max:100','db_password'=>'nullable|string|max:500',
            'smtp_host'=>'nullable|string|max:255','smtp_port'=>'nullable|integer|in:465,587','smtp_user'=>'nullable|string|max:255','smtp_password'=>'nullable|string|max:500','smtp_from'=>'nullable|email|max:254',
            'logo'=>'nullable|image|mimes:jpg,jpeg,png,webp|max:2048|dimensions:max_width=4096,max_height=4096',
            'login_art'=>'nullable|image|mimes:jpg,jpeg,png,webp|max:4096|dimensions:max_width=4096,max_height=4096',
        ]);
        $url = parse_url($v['site_url']);
        if (!empty($url['user']) || !empty($url['pass']) || !empty($url['query']) || !empty($url['fragment']) || !empty(trim($url['path']??'','/'))) throw ValidationException::withMessages(['site_url'=>'Use the HTTPS origin only.']);
        if (!empty($v['smtp_host']) && (empty($v['smtp_port']) || empty($v['smtp_from']))) throw ValidationException::withMessages(['smtp_host'=>'Provide SMTP port and sender address.']);
        $lock = fopen(InstallationState::path('setup.lock'),'c');
        if (!$lock || !flock($lock, LOCK_EX | LOCK_NB)) abort(409,'Installation already in progress.');
        try {
            abort_if(InstallationState::installed(),404);
            abort_unless(InstallationState::verifyKey($v['setup_key']),403);
            $db = ['host'=>$v['db_host'],'port'=>(string)$v['db_port'],'database'=>$v['db_name'],'username'=>$v['db_user'],'password'=>$v['db_password']??'','url'=>null];
            config(['database.default'=>'pgsql','database.connections.pgsql'=>array_replace(config('database.connections.pgsql'),$db)]);
            DB::purge('pgsql');
            try { DB::connection()->getPdo(); } catch (\Throwable $e) { throw ValidationException::withMessages(['db_host'=>'Database connection failed. Check credentials and permissions.']); }
            // Never overwrite an existing installation or a partially initialized database.
            if (DB::selectOne("select count(*) as total from information_schema.tables where table_schema = current_schema()")->total > 0) throw ValidationException::withMessages(['db_name'=>'Use a new empty database/schema. Existing tables were detected.']);
            $smtp = null;
            if (!empty($v['smtp_host'])) {
                $smtp = ['transport'=>'smtp','scheme'=>(int)$v['smtp_port']===465?'smtps':'smtp','host'=>$v['smtp_host'],'port'=>(int)$v['smtp_port'],'username'=>$v['smtp_user']??null,'password'=>$v['smtp_password']??null,'timeout'=>10,'require_tls'=>true];
                config(['mail.mailers.smtp'=>$smtp,'mail.from.address'=>$v['smtp_from'],'mail.from.name'=>$v['site_name']]);
                try { Mail::mailer('smtp')->raw('Polyversal Music installation SMTP test.',fn($message)=>$message->to($v['email'])->subject('Polyversal SMTP verification')); }
                catch (\Throwable $e) { throw ValidationException::withMessages(['smtp_host'=>'SMTP test failed. Check the TLS settings and credentials.']); }
            }
            if (Artisan::call('migrate',['--force'=>true])!==0 || !Schema::hasTable('users')) throw ValidationException::withMessages(['db_name'=>'Migration failed. Use the recovery instructions before retrying.']);
            $logo = null;
            if ($request->hasFile('logo')) {
                $upload=$request->file('logo'); $ext=$upload->guessExtension();
                $logo='logo.'.$ext; $upload->move(config('polyversal.data_path'),$logo);
                chmod(InstallationState::path($logo),0600);
            }
            $loginArt=null;
            if ($request->hasFile('login_art')) {
                $upload=$request->file('login_art');
                $loginArt='login-art-'.bin2hex(random_bytes(16)).'.'.$upload->guessExtension();
                $upload->move(config('polyversal.data_path'),$loginArt);
                chmod(InstallationState::path($loginArt),0600);
            }
            DB::transaction(function() use ($v,$logo,$smtp,$loginArt) {
                $owner=new User(['name'=>$v['name'],'username'=>strtolower($v['username']),'email'=>strtolower($v['email']),'password'=>$v['password']]);
                $owner->role='owner'; $owner->save();
                Setting::put('site',['name'=>$v['site_name'],'timezone'=>$v['timezone'],'currency'=>$v['currency'],'logo'=>$logo,'login_art'=>$loginArt]);
                if ($smtp) Setting::put('smtp',['encrypted'=>Crypt::encryptString(json_encode(['mailer'=>$smtp,'from'=>$v['smtp_from']],JSON_THROW_ON_ERROR))]);
                DB::table('audit_events')->insert(['user_id'=>$owner->id,'event'=>'installation.completed','created_at'=>now()]);
            });
            InstallationState::write(['database'=>$db,'url'=>rtrim($v['site_url'],'/'),'version'=>config('polyversal.version')]);
            @unlink(InstallationState::path('setup-key.hash'));
            @unlink(InstallationState::path('setup-key.txt'));
            $request->session()->regenerateToken();
            return redirect('/login')->with('status','Installation completed. Sign in to Label Control.');
        } finally { flock($lock,LOCK_UN); fclose($lock); }
    }
}
