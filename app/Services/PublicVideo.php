<?php
namespace App\Services;
use Illuminate\Support\Facades\DB;
final class PublicVideo
{
    public static function query(){
        return DB::table('videos as v')->join('artists as a','a.id','=','v.artist_id')->where('v.status','published')->where('a.active',true)->where('a.published',true)->select('v.id','v.title','v.youtube_id','v.description','a.name as artist_name','a.slug as artist_slug');
    }
    public static function featured(){return self::query()->where('v.featured',true)->orderByDesc('v.updated_at')->first();}
}
