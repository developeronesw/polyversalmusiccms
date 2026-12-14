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
        return Inertia::render('WebsiteStudio',['content'=>WebsiteContent::settings(),'homeBlocks'=>Setting::read('homepage_sections',[]),'websiteMedia'=>DB::table('website_media')->orderByDesc('id')->get(['id','filename']),'artists'=>WebsiteContent::roster()->orderBy('name')->limit(200)->get(),'releases'=>PublicMusic::cards()->orderBy('r.title')->limit(200)->get(),'pages'=>$pages,'videos'=>\App\Services\PublicVideo::query()->orderBy('v.title')->limit(200)->get(),'links'=>WebsiteContent::LINKS,'view'=>in_array($r->query('view'),['slides','featured','pages','navigation','homepage','media'],true)?$r->query('view'):'slides']);
    }
    public function save(Request $r) {
        $v=$r->validate([
            'slides'=>'present|array|max:8','slides.*'=>'required|array:type,id,headline,description,enabled,image_id,mobile_image_id,target,cta','slides.*.type'=>'required|in:artist,release,custom','slides.*.id'=>'nullable|integer|min:1','slides.*.headline'=>'nullable|string|max:120','slides.*.description'=>'nullable|string|max:240','slides.*.enabled'=>'sometimes|boolean','slides.*.image_id'=>'nullable|integer|exists:website_media,id','slides.*.mobile_image_id'=>'nullable|integer|exists:website_media,id','slides.*.target'=>'nullable|string|max:40','slides.*.cta'=>'nullable|string|max:40',
            'rotation_seconds'=>'sometimes|integer|min:3|max:30','auto_rotate'=>'sometimes|boolean',
            'featured_artists'=>'present|array|max:12','featured_artists.*'=>'required|integer|distinct|min:1',
            'featured_releases'=>'present|array|max:12','featured_releases.*'=>'required|integer|distinct|min:1',
            'navigation'=>'present|array|max:8','navigation.*'=>'required|array:target,label,side','navigation.*.target'=>'required|string|max:40|distinct','navigation.*.label'=>'required|string|max:24','navigation.*.side'=>'required|in:left,right',
        ]);
        $artists=array_map('intval',$v['featured_artists']);$releases=array_map('intval',$v['featured_releases']);$seen=[];
        foreach($v['slides'] as &$slide){
            $slide['enabled']=(bool)($slide['enabled']??true);
            $slide['headline']=$slide['headline']??'';$slide['description']=$slide['description']??'';
            if($slide['type']==='custom'){
                if(trim($slide['headline'])===''||empty($slide['image_id']))throw ValidationException::withMessages(['slides'=>'Custom campaigns require a headline and a desktop image.']);
                $slide['target']=$slide['target']??'';$slide['cta']=$slide['cta']??'';
                if($slide['target']!==''&&!WebsiteContent::destination($slide['target']))throw ValidationException::withMessages(['slides'=>'Choose a valid campaign destination.']);
                $slide['id']=null;continue;
            }
            if(empty($slide['id']))throw ValidationException::withMessages(['slides'=>'Choose a campaign target.']);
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
        $existing=WebsiteContent::settings();
        $v['rotation_seconds']=$v['rotation_seconds']??$existing['rotation_seconds'];$v['auto_rotate']=(bool)($v['auto_rotate']??$existing['auto_rotate']);
        DB::transaction(function()use($r,$v){Setting::put('website_content',$v);$this->audit($r,'website.content_saved',['slides'=>count($v['slides'])]);});
        return back()->with('status','Website content saved.');
    }
    public function saveHomepage(Request $r) {
        $v=$r->validate(['blocks'=>'present|array|max:30','blocks.*'=>'required|array:type,text,height,image_id,placement,enabled','blocks.*.type'=>'required|in:html,image,heading,paragraph,banner','blocks.*.text'=>'nullable|string|max:20000','blocks.*.height'=>'nullable|integer|min:120|max:1600','blocks.*.image_id'=>'nullable|integer|exists:website_media,id','blocks.*.placement'=>'required|in:hero,releases,discovery,pass','blocks.*.enabled'=>'required|boolean']);
        foreach($v['blocks'] as $i=>&$b){
            $b['text']=$b['text']??'';
            if($b['type']==='image'){
                if(empty($b['image_id'])||trim($b['text'])===''||mb_strlen($b['text'])>4000)throw ValidationException::withMessages(['blocks.'.$i.'.text'=>'Choose an image and supply descriptive alt text (maximum 4,000 characters).']);
            }else{
                unset($b['image_id']);
                if(trim($b['text'])===''||($b['type']!=='html'&&mb_strlen($b['text'])>4000))throw ValidationException::withMessages(['blocks.'.$i.'.text'=>'Enter content within the allowed length.']);
            }
            if($b['type']!=='html')unset($b['height']);
        }unset($b);
        DB::transaction(function()use($r,$v){Setting::put('homepage_sections',$v['blocks']);$this->audit($r,'website.homepage_saved',['blocks'=>count($v['blocks'])]);});
        return back()->with('status','Homepage sections saved.');
    }
    public function uploadMedia(Request $r) {
        $r->validate(['file'=>'required|image|mimes:jpg,jpeg,png,webp|max:2048|dimensions:max_width=4096,max_height=4096']);
        $file=$r->file('file');$mime=$file->getMimeType();
        abort_unless(in_array($mime,['image/jpeg','image/png','image/webp'],true),422);
        $data=file_get_contents($file->getRealPath());
        if($data===false||strlen($data)>2097152)throw ValidationException::withMessages(['file'=>'Unable to read image or file exceeds 2 MB.']);
        DB::transaction(function()use($r,$file,$mime,$data){
            if(DB::table('website_media')->count()>=100)throw ValidationException::withMessages(['file'=>'Website media limit reached (100 images).']);
            $id=DB::table('website_media')->insertGetId(['filename'=>\Illuminate\Support\Str::limit(basename($file->getClientOriginalName()),250,''),'mime'=>$mime,'data'=>base64_encode($data),'created_at'=>now()]);
            $this->audit($r,'website.media_uploaded',['id'=>$id]);
        });
        return back()->with('status','Public website image uploaded.');
    }
    public function media(int $id) {
        $asset=DB::table('website_media')->where('id',$id)->first();
        abort_unless($asset&&in_array($asset->mime,['image/jpeg','image/png','image/webp'],true),404);
        $data=base64_decode($asset->data,true);abort_if($data===false,404);
        return response($data,200,['Content-Type'=>$asset->mime,'X-Content-Type-Options'=>'nosniff','Cache-Control'=>'public, max-age=86400','Content-Disposition'=>'inline']);
    }
    public function savePage(Request $r,?int $id=null) {
        $v=$r->validate(['slug'=>['required','string','max:120','regex:/^[a-z0-9]+(?:-[a-z0-9]+)*$/D',Rule::unique('custom_pages','slug')->ignore($id)],'title'=>'required|string|max:160','published'=>'required|boolean','blocks'=>'present|array|max:30','blocks.*'=>'required|array:type,text,height,target','blocks.*.type'=>'required|in:heading,paragraph,quote,html,artist,release,video,artist_image,release_image,artist_grid,release_grid,button,banner','blocks.*.text'=>'nullable|string|max:20000','blocks.*.height'=>'nullable|integer|min:120|max:1600','blocks.*.target'=>'nullable|string|max:40']);
        $v['blocks']=\App\Services\PageBlocks::validate($v['blocks']);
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
        $page->blocks=\App\Services\PageBlocks::resolve(json_decode($page->blocks,true,32,JSON_THROW_ON_ERROR));
        return Inertia::render('CustomPage',['site'=>Setting::read('site',[]),'contentPage'=>$page]);
    }
}
