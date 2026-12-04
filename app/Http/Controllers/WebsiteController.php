<?php
namespace App\Http\Controllers;
use App\Models\Setting;
use App\Services\WebsiteContent;
use App\Services\PublicMusic;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;

final class WebsiteController
{
    private function audit(Request $r,string $event,array $details): void {
        DB::table('audit_events')->insert(['user_id'=>$r->user()->id,'event'=>$event,'details'=>json_encode($details,JSON_THROW_ON_ERROR),'created_at'=>now()]);
    }
    public function index(Request $r) {
        $pages=DB::table('custom_pages')->orderBy('title')->limit(200)->get()->map(function($p){$p->blocks=json_decode($p->blocks,true,32,JSON_THROW_ON_ERROR);return $p;});
        return Inertia::render('WebsiteStudio',['content'=>WebsiteContent::settings(),'artists'=>WebsiteContent::roster()->orderBy('name')->limit(200)->get(),'releases'=>PublicMusic::cards()->orderBy('r.title')->limit(200)->get(),'pages'=>$pages,'links'=>WebsiteContent::LINKS,'view'=>in_array($r->query('view'),['slides','featured','pages','navigation'],true)?$r->query('view'):'slides']);
    }
    public function save(Request $r) {
        $v=$r->validate([
            'slides'=>'present|array|max:8','slides.*'=>'required|array:type,id,headline,description','slides.*.type'=>'required|in:artist,release','slides.*.id'=>'required|integer|min:1','slides.*.headline'=>'nullable|string|max:120','slides.*.description'=>'nullable|string|max:240',
            'featured_artists'=>'present|array|max:12','featured_artists.*'=>'required|integer|distinct|min:1',
            'featured_releases'=>'present|array|max:12','featured_releases.*'=>'required|integer|distinct|min:1',
            'navigation'=>'present|array|max:8','navigation.*'=>'required|array:target,label,side','navigation.*.target'=>'required|string|max:40|distinct','navigation.*.label'=>'required|string|max:24','navigation.*.side'=>'required|in:left,right',
        ]);
        $artists=array_map('intval',$v['featured_artists']);$releases=array_map('intval',$v['featured_releases']);$seen=[];
        foreach($v['slides'] as &$slide){
            $slide['id']=(int)$slide['id'];$key=$slide['type'].':'.$slide['id'];
            if(isset($seen[$key]))throw ValidationException::withMessages(['slides'=>'Duplicate campaign target.']);
            $seen[$key]=true;
            if($slide['type']==='artist')$artists[]=$slide['id'];else $releases[]=$slide['id'];
            $slide['headline']=$slide['headline']??'';$slide['description']=$slide['description']??'';
        }unset($slide);
        if(WebsiteContent::roster()->whereIn('id',$artists)->count()!==count(array_unique($artists))||PublicMusic::releases()->whereIn('r.id',$releases)->count()!==count(array_unique($releases)))throw ValidationException::withMessages(['slides'=>'Choose currently published artists and releases.']);
        if(count(array_filter($v['navigation'],fn($n)=>$n['side']==='left'))>5||count(array_filter($v['navigation'],fn($n)=>$n['side']==='right'))>3)throw ValidationException::withMessages(['navigation'=>'Use at most five left links and three right links to preserve the approved header.']);
        foreach($v['navigation'] as $item){
            if(isset(WebsiteContent::LINKS[$item['target']]))continue;
            if(!preg_match('/^page:([1-9][0-9]{0,15})$/D',$item['target'],$m)||!DB::table('custom_pages')->where('id',(int)$m[1])->where('published',true)->exists())throw ValidationException::withMessages(['navigation'=>'Choose a published custom page or built-in destination.']);
        }
        $v['featured_artists']=array_map('intval',$v['featured_artists']);$v['featured_releases']=array_map('intval',$v['featured_releases']);
        DB::transaction(function()use($r,$v){Setting::put('website_content',$v);$this->audit($r,'website.content_saved',['slides'=>count($v['slides'])]);});
        return back()->with('status','Website content saved.');
    }
    public function savePage(Request $r,?int $id=null) {
        $v=$r->validate(['slug'=>['required','string','max:120','regex:/^[a-z0-9]+(?:-[a-z0-9]+)*$/D',Rule::unique('custom_pages','slug')->ignore($id)],'title'=>'required|string|max:160','published'=>'required|boolean','blocks'=>'present|array|max:30','blocks.*'=>'required|array:type,text,height','blocks.*.type'=>'required|in:heading,paragraph,quote,html','blocks.*.text'=>'required|string|max:20000','blocks.*.height'=>'nullable|integer|min:120|max:1600']);
        foreach($v['blocks'] as $i=>&$block){
            if($block['type']!=='html'){
                if(mb_strlen($block['text'])>4000)throw ValidationException::withMessages(['blocks.'.$i.'.text'=>'Text blocks are limited to 4,000 characters.']);
                unset($block['height']);
            }else $block['height']=(int)($block['height']??320);
        }unset($block);
        $v['blocks']=json_encode($v['blocks'],JSON_THROW_ON_ERROR);
        DB::transaction(function()use($r,$id,$v){
            if($id===null)$id=DB::table('custom_pages')->insertGetId($v+['created_at'=>now(),'updated_at'=>now()]);
            else {abort_unless(DB::table('custom_pages')->where('id',$id)->lockForUpdate()->first(),404);DB::table('custom_pages')->where('id',$id)->update($v+['updated_at'=>now()]);}
            $this->audit($r,'website.page_saved',['id'=>$id]);
        });
        return back()->with('status','Custom page saved.');
    }
    public function show(string $slug) {
        $page=DB::table('custom_pages')->where('slug',$slug)->where('published',true)->first(['title','slug','blocks']);
        abort_unless($page,404);
        $page->blocks=json_decode($page->blocks,true,32,JSON_THROW_ON_ERROR);
        return Inertia::render('CustomPage',['site'=>Setting::read('site',[]),'contentPage'=>$page]);
    }
}
