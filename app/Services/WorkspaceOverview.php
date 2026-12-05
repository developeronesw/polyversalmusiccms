<?php
namespace App\Services;
use App\Models\User;
use Illuminate\Support\Facades\DB;
final class WorkspaceOverview
{
    public static function read(User $user,bool $artist,int $days):array{
        $label=$user->hasAnyRole(['owner','administrator'])&&!$artist;
        $owner=$user->role==='owner'&&!$artist;
        $allowed=$artist||$label;
        $alpha=(bool)config('polyversal.label_alpha');
        $legal=$alpha&&$user->hasVerifiedEmail()&&($artist||$owner);
        $catalog=$allowed?CatalogOverview::forArtist($user,$label):null;
        $pulse=null;
        if($legal){
            $q=DB::table('play_sessions')->whereIn('artist_id',CatalogAccess::artists($user,$label)->select('id'))->where('created_at','>=',now()->subDays($days))->whereNotNull('qualified_at');
            $pulse=['qualified'=>(clone $q)->count(),'listeners'=>(clone $q)->distinct()->count('viewer_hash')];
        }
        // Only show this actor's events outside the owner-only audit page.
        $activity=DB::table('audit_events')->where('user_id',$user->id)->orderByDesc('id')->limit(5)->get(['id','event','created_at']);
        $campaign=$label?WebsiteContent::homepage()['slides']:[];
        return ['overview'=>$catalog,'pulse'=>$pulse,'activity'=>$activity,'campaigns'=>$campaign,'days'=>$days,'legalEnabled'=>$legal];
    }
}
