<?php
namespace App\Services;

use App\Models\Setting;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/** Durable administrator authorization. This service never invokes privileged commands. */
final class UpgradeRequests
{
    public static function candidates(): array
    {
        $items=[];
        foreach(glob(InstallationState::path('updates/verified-*.zip'))?:[] as $path){
            if (is_link($path)||!preg_match('/^verified-(\d+\.\d+\.\d+)-([a-f0-9]{64})\.zip$/D',basename($path),$m)) continue;
            if (!version_compare($m[1],config('polyversal.version'),'>') || !is_file($path.'.manifest') || !is_file($path.'.sig')) continue;
            $items[]=['version'=>$m[1],'sha256'=>$m[2]];
        }
        usort($items,fn($a,$b)=>version_compare($b['version'],$a['version']));
        return array_slice($items,0,20);
    }
    public static function verify(string $version,string $digest): void
    {
        if (!preg_match('/^\d+\.\d+\.\d+$/D',$version)||!preg_match('/^[a-f0-9]{64}$/D',$digest)||!version_compare($version,config('polyversal.version'),'>')) throw new RuntimeException('Invalid release.');
        $path=InstallationState::path('updates/verified-'.$version.'-'.$digest.'.zip');
        $key=InstallationState::path('update-public.pem');
        foreach([$path=>268435456,$path.'.manifest'=>65536,$path.'.sig'=>16384,$key=>65536] as $file=>$limit)
            if (is_link($file)||!is_file($file)||filesize($file)<1||filesize($file)>$limit) throw new RuntimeException('Missing staged release.');
        $m=ReleaseStager::verifyManifest(file_get_contents($path.'.manifest'),base64_decode(trim(file_get_contents($path.'.sig')),true),file_get_contents($key),$version);
        if (!hash_equals($digest,$m['sha256'])||filesize($path)!==$m['size']||!hash_equals($digest,hash_file('sha256',$path))) throw new RuntimeException('Staged release integrity failed.');
        ReleaseStager::inspectArchive($path,$version);
    }
    private static function lock(): Setting
    {
        DB::table('settings')->insertOrIgnore(['key'=>'upgrade_request','value'=>'{}','created_at'=>now(),'updated_at'=>now()]);
        return Setting::where('key','upgrade_request')->lockForUpdate()->firstOrFail();
    }
    public static function request(User $user,string $version,string $digest): array
    {
        if (!config('polyversal.managed_updates')||!$user->hasAnyRole(['owner','administrator'])) throw new RuntimeException('Managed updates are not enabled.');
        self::verify($version,$digest);
        return DB::transaction(function()use($user,$version,$digest){
            $row=self::lock();
            $existing=$row->value;
            if (in_array($existing['status']??'', ['running','review_required'],true) || (($existing['status']??'')==='pending' && ($existing['requested_at']??0)>=time()-3600)) throw new RuntimeException('An upgrade request is already pending.');
            $record=['id'=>bin2hex(random_bytes(16)),'version'=>$version,'sha256'=>$digest,'actor'=>$user->id,'mfa_version'=>$user->mfa_version,'status'=>'pending','requested_at'=>time()];
            $row->value=$record;$row->save();
            DB::table('audit_events')->insert(['user_id'=>$user->id,'event'=>'update.activation_requested','details'=>json_encode($record,JSON_THROW_ON_ERROR),'created_at'=>now()]);
            return $record;
        });
    }
    public static function claim(string $version,string $digest): ?array
    {
        return DB::transaction(function()use($version,$digest){
            $row=self::lock();$record=$row->value;
            if (!config('polyversal.managed_updates')||($record['status']??'')!=='pending'||($record['version']??'')!==$version||($record['sha256']??'')!==$digest) return null;
            $user=User::find($record['actor']??0);
            if (!$user||!$user->hasAnyRole(['owner','administrator'])||$user->mfa_version!==$record['mfa_version']||($record['requested_at']??0)<time()-3600) {
                $record['status']='expired';$row->value=$record;$row->save();return null;
            }
            self::verify($version,$digest);
            $record['status']='running';$row->value=$record;$row->save();return $record;
        });
    }
    public static function finish(string $id,string $status): void
    {
        if (!preg_match('/^[a-f0-9]{32}$/D',$id)||!in_array($status,['completed','failed','review_required'],true)) throw new RuntimeException('Invalid request state.');
        DB::transaction(function()use($id,$status){
            $row=self::lock();$record=$row->value;
            if (($record['id']??'')!==$id||($record['status']??'')!=='running') throw new RuntimeException('Request no longer running.');
            $record['status']=$status;$record['finished_at']=time();$row->value=$record;$row->save();
            DB::table('audit_events')->insert(['user_id'=>null,'event'=>'update.'.$status,'details'=>json_encode(['id'=>$id,'version'=>$record['version']],JSON_THROW_ON_ERROR),'created_at'=>now()]);
        });
    }
}
