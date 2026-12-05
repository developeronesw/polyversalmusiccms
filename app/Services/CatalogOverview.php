<?php
namespace App\Services;
use App\Models\User;
use Illuminate\Support\Facades\DB;
final class CatalogOverview
{
    public static function forArtist(User $user,bool $label=false): array
    {
        $artists=CatalogAccess::artists($user,$label);
        $ids=(clone $artists)->select('id');
        $releases=DB::table('releases')->whereIn('artist_id',clone $ids);
        $tracks=DB::table('tracks')->whereIn('release_id',(clone $releases)->select('id'));
        return [
            'profiles'=>(clone $artists)->count(),
            'published'=>(clone $releases)->where('status','published')->count(),
            'drafts'=>(clone $releases)->where('status','draft')->count(),
            'held'=>(clone $releases)->where('status','held')->count(),
            'ready'=>(clone $tracks)->where('status','ready')->count(),
            'pending'=>(clone $tracks)->whereIn('status',['queued','processing'])->count(),
            'failed'=>(clone $tracks)->where('status','failed')->count(),
            'videos'=>DB::table('videos')->whereIn('artist_id',clone $ids)->count(),
            'recent'=>(clone $releases)->orderByDesc('updated_at')->limit(6)->get(['id','title','status','updated_at']),
        ];
    }
}
