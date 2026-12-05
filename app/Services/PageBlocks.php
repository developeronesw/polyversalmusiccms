<?php
namespace App\Services;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
final class PageBlocks
{
    public const MEDIA=['artist','release','video','artist_image','release_image'];
    public static function resolve(array $blocks): array
    {
        $out=[];
        foreach($blocks as $b){
            $type=$b['type'];
            if(in_array($type,self::MEDIA,true)){
                $id=(int)($b['target']??0);
                $record=match($type){
                    'artist','artist_image'=>WebsiteContent::roster()->where('id',$id)->first(),
                    'release','release_image'=>PublicMusic::cards()->where('r.id',$id)->first(),
                    'video'=>PublicVideo::query()->where('v.id',$id)->first(),
                };
                if(!$record||(str_ends_with($type,'_image')&&!$record->artwork_id))continue;
                $b['record']=$record;
            }elseif($type==='button'){
                $target=$b['target']??'';
                if(isset(WebsiteContent::LINKS[$target]))$b['url']=WebsiteContent::LINKS[$target][1];
                elseif(preg_match('/^page:([1-9][0-9]{0,15})$/D',$target,$m)){
                    $page=DB::table('custom_pages')->where('id',(int)$m[1])->where('published',true)->first(['slug']);
                    if(!$page)continue;
                    $b['url']='/pages/'.$page->slug;
                }else continue;
            }elseif($type==='artist_grid')$b['records']=WebsiteContent::roster()->orderBy('name')->limit(12)->get();
            elseif($type==='release_grid')$b['records']=PublicMusic::cards()->orderByDesc('r.updated_at')->limit(12)->get();
            $out[]=$b;
        }
        return $out;
    }
    public static function validate(array $blocks): array
    {
        $result=[];
        foreach($blocks as $i=>$b){
            $type=$b['type'];$text=$b['text']??'';
            $error=fn($msg)=>ValidationException::withMessages(['blocks.'.$i.'.text'=>$msg]);
            $clean=['type'=>$type,'text'=>$text];
            if($type==='html'){
                if(trim($text)==='')throw $error('Enter HTML source.');
                $clean['height']=(int)($b['height']??320);
            }elseif(in_array($type,['heading','paragraph','quote','banner','button'],true)){
                if(trim($text)===''||mb_strlen($text)>4000)throw $error('Enter text (maximum 4,000 characters).');
            }elseif(mb_strlen($text)>4000)throw $error('Caption exceeds 4,000 characters.');
            if(in_array($type,self::MEDIA,true)){
                $target=filter_var($b['target']??null,FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]);
                if($target===false)throw $error('Choose a published media target.');
                $clean['target']=(string)$target;
                if(!self::resolve([$clean]))throw $error('The selected public media is unavailable.');
            }elseif($type==='button'){
                $clean['target']=(string)($b['target']??'');
                if(!self::resolve([$clean]))throw $error('Choose a published page or built-in destination.');
            }
            $result[]=$clean;
        }
        return $result;
    }
}
