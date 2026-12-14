<?php
namespace App\Services;
use App\Models\Setting;
use Illuminate\Support\Facades\DB;

final class WebsiteContent
{
    public const LINKS=['home'=>['Home','/'],'music'=>['Music','/music'],'beats'=>['Beats','/beats'],'artists'=>['Artists','/artists'],'videos'=>['Videos','/videos'],'pass'=>['Stream Pass','/#stream-pass'],'store'=>['Store','/store'],'vault'=>['The Vault','/store'],'about'=>['About','/#about']];
    public static function defaults(): array {
        return ['slides'=>[],'rotation_seconds'=>6,'auto_rotate'=>true,'featured_artists'=>[],'featured_releases'=>[],'navigation'=>array_map(fn($key)=>['target'=>$key,'label'=>self::LINKS[$key][0],'side'=>in_array($key,['store','vault','about'])?'right':'left'],array_values(array_filter(array_keys(self::LINKS),fn($key)=>$key!=='beats')))];
    }
    public static function settings(): array {return array_replace(self::defaults(),Setting::read('website_content',[]));}
    public static function roster() {return DB::table('artists')->where('active',true)->where('published',true)->select('id','name','slug','genre','artwork_id');}
    public static function navigation(): array {
        $result=[];
        foreach(self::settings()['navigation'] as $item){
            $target=$item['target'];
            if(isset(self::LINKS[$target]))$url=self::LINKS[$target][1];
            elseif(preg_match('/^page:([1-9][0-9]{0,15})$/D',$target,$m)){
                $page=DB::table('custom_pages')->where('id',(int)$m[1])->where('published',true)->first(['slug']);
                if(!$page)continue;
                $url='/pages/'.$page->slug;
            }else continue;
            $result[]=['label'=>$item['label'],'url'=>$url,'side'=>$item['side']];
        }
        return $result;
    }
    public static function destination(string $target): ?string {
        if(isset(self::LINKS[$target]))return self::LINKS[$target][1];
        if(preg_match('/^page:([1-9][0-9]{0,15})$/D',$target,$m)){
            $slug=DB::table('custom_pages')->where('id',(int)$m[1])->where('published',true)->value('slug');
            return $slug?'/pages/'.$slug:null;
        }
        return null;
    }
    public static function homepage(): array {
        $s=self::settings();$slides=[];
        foreach($s['slides'] as $position=>$slide){
            if(!($slide['enabled']??true))continue;
            if($slide['type']==='custom'){
                $url=self::destination($slide['target']??'');
                $slides[]=['key'=>'custom-'.$position,'name'=>$slide['headline'],'kicker'=>'Polyversal / Campaign','description'=>$slide['description']??'','artwork_id'=>null,'image_url'=>!empty($slide['image_id'])?'/website-media/'.$slide['image_id']:null,'mobile_image_url'=>!empty($slide['mobile_image_id'])?'/website-media/'.$slide['mobile_image_id']:null,'url'=>$url,'cta'=>$url?($slide['cta']?:'Explore'):null];
            }elseif($slide['type']==='artist'){
                $a=self::roster()->where('id',$slide['id'])->first();
                if(!$a)continue;
                $slides[]=['key'=>'artist-'.$a->id,'name'=>$slide['headline']?:$a->name,'kicker'=>'Artist spotlight','description'=>$slide['description']?:($a->genre??''),'artwork_id'=>$a->artwork_id,'url'=>'/artists/'.$a->slug,'cta'=>'Explore artist'];
            }else{
                $r=PublicMusic::cards()->where('r.id',$slide['id'])->first();
                if(!$r)continue;
                $slides[]=['key'=>'release-'.$r->id,'name'=>$slide['headline']?:$r->title,'kicker'=>$r->artist_name,'description'=>$slide['description']?:'Discover the release.','artwork_id'=>$r->artwork_id,'url'=>'/music/'.$r->artist_slug.'/'.$r->slug,'cta'=>'Listen now'];
            }
        }
        if(!$slides&&!$s['slides']){
            foreach(self::roster()->orderBy('name')->limit(4)->get() as $a)$slides[]=['key'=>'artist-'.$a->id,'name'=>$a->name,'kicker'=>'Artist spotlight','description'=>$a->genre??'Meet the artist behind the sound.','artwork_id'=>$a->artwork_id,'url'=>'/artists/'.$a->slug,'cta'=>'Explore artist'];
        }
        $artists=self::roster()->orderBy('name')->limit(12)->get();
        $releases=PublicMusic::cards()->orderByDesc('r.updated_at')->limit(12)->get();
        if($s['featured_artists'])$artists=self::roster()->whereIn('id',$s['featured_artists'])->get()->sortBy(fn($a)=>array_search($a->id,$s['featured_artists']))->values();
        if($s['featured_releases'])$releases=PublicMusic::cards()->whereIn('r.id',$s['featured_releases'])->get()->sortBy(fn($r)=>array_search($r->id,$s['featured_releases']))->values();
        $featuredVideo=PublicVideo::featured();
        $rotationSeconds=max(3,min(30,(int)$s['rotation_seconds']));$autoRotate=(bool)$s['auto_rotate'];
        $homeBlocks=array_values(array_filter(Setting::read('homepage_sections',[]),fn($b)=>$b['enabled']??true));
        return compact('slides','artists','releases','featuredVideo','rotationSeconds','autoRotate','homeBlocks');
    }
}
