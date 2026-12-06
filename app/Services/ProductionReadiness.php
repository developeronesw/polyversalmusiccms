<?php
namespace App\Services;
use App\Models\Setting;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Redis;
final class ProductionReadiness
{
    public static function checks():array{
        $r=[];
        $check=function(string $name,callable $fn)use(&$r){try{$r[$name]=(bool)$fn();}catch(\Throwable $e){$r[$name]=false;}};
        $check('Installed encrypted state',fn()=>InstallationState::installed()&&is_array(InstallationState::read()));
        $check('HTTPS configured origin',fn()=>parse_url(InstallationState::read()['url'],PHP_URL_SCHEME)==='https');
        $check('Debug disabled',fn()=>config('app.debug')===false);
        $check('Private application key configured',fn()=>is_string(config('app.key'))&&strlen(config('app.key'))>=32);
        $check('Private data directory permissions',fn()=>is_dir(config('polyversal.data_path'))&&(fileperms(config('polyversal.data_path'))&0077)===0);
        $check('PostgreSQL connectivity',fn()=>DB::connection()->getDriverName()==='pgsql'&&(int)DB::selectOne('select 1 as healthy')->healthy===1);
        $check('Redis connectivity',function(){Redis::connection()->ping();return true;});
        $check('Encrypted SMTP configured',function(){
            $s=Setting::read('smtp',[]);$v=json_decode(\Illuminate\Support\Facades\Crypt::decryptString($s['encrypted']??''),true,32,JSON_THROW_ON_ERROR);
            return in_array((int)($v['mailer']['port']??0),[465,587],true)&&!empty($v['from'])&&($v['mailer']['require_tls']??false)===true;
        });
        $check('Legal scanner required and daemon responding',function(){
            if(!config('polyversal.legal_scan_required')||!is_executable('/usr/bin/clamdscan'))return false;
            $path=tempnam(sys_get_temp_dir(),'pv-scan-');
            if($path===false)return false;
            try{chmod($path,0600);file_put_contents($path,'Polyversal scanner readiness check');LegalScan::check($path);return true;}finally{unlink($path);}
        });
        $check('Release verification public key installed',function(){
            $p=InstallationState::path('update-public.pem');return is_file($p)&&openssl_pkey_get_public(file_get_contents($p))!==false;
        });
        $check('No pending database migrations',function(){
            $ran=DB::table('migrations')->pluck('migration')->all();
            foreach(glob(database_path('migrations/*.php')) as $p)if(!in_array(basename($p,'.php'),$ran,true))return false;
            return true;
        });
        $check('Local financial ledger and pending operations clear',fn()=>FinancialIntegrity::clear());
        // Explicit engineering blocker: do not confuse passing infrastructure
        // checks with a live commerce implementation or an approved release.
        $r['Live commerce and refund/dispute reconciliation implemented']=false;
        $check('Stable version (not alpha/test)',fn()=>preg_match('/^\d+\.\d+\.\d+$/D',(string)config('polyversal.version'))===1);
        return $r;
    }
}
