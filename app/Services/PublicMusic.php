<?php
namespace App\Services;

use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

final class PublicMusic
{
    public static function releases(): Builder
    {
        return DB::table('releases as r')->join('artists as a','a.id','=','r.artist_id')
            ->where('r.status','published')->where('a.active',true)->where('a.published',true)
            ->where(fn($q)=>$q->whereNull('r.release_date')->orWhere('r.release_date','<=',now()->toDateString()));
    }

    public static function tracks(): Builder
    {
        return self::releases()->join('tracks as t','t.release_id','=','r.id')
            ->join('media_assets as m','m.id','=','t.preview_id')
            ->where('t.status','ready')->where('m.kind','audio_preview')->where('m.mime','audio/mpeg')
            ->whereColumn('m.artist_id','r.artist_id')->whereBetween('t.preview_duration_ms',[1,45000])
            ->whereBetween('m.bytes',[1,1000000]);
    }
    public static function cards(): Builder
    {
        return self::releases()->select('r.id','r.title','r.slug','r.kind','r.artwork_id','r.release_date','a.name as artist_name','a.slug as artist_slug');
    }
}
