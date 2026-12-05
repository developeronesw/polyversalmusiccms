<?php
namespace App\Http\Controllers;
use App\Models\Setting;
use App\Services\CatalogAccess;
use App\Services\PublicVideo;
use App\Services\YouTubeId;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;

final class VideoController
{
    private function label(Request $r):bool{return $r->is('admin/*');}
    public function index(Request $r){
        $label=$this->label($r);$artists=CatalogAccess::artists($r->user(),$label)->orderBy('name')->limit(200)->get(['id','name']);
        $videos=DB::table('videos')->whereIn('artist_id',$artists->pluck('id'))->orderByDesc('id')->paginate(30);
        return Inertia::render('VideoStudio',['artists'=>$artists,'videos'=>$videos,'label'=>$label]);
    }
    public function save(Request $r,?int $id=null){
        $v=$r->validate(['artist_id'=>'required|integer|min:1','title'=>'required|string|max:180','youtube'=>'required|string|max:500','description'=>'nullable|string|max:5000','publish'=>'required|boolean','featured'=>'sometimes|boolean']);
        $label=$this->label($r);
        $artist=CatalogAccess::artist($r->user(),$label,(int)$v['artist_id']);
        $youtube=YouTubeId::parse($v['youtube']);
        if(!$youtube)throw ValidationException::withMessages(['youtube'=>'Enter a valid YouTube video ID or HTTPS YouTube URL.']);
        if(!$label&&!empty($v['featured']))abort(403);
        DB::transaction(function()use($r,$id,$v,$label,$artist,$youtube){
            $artist=CatalogAccess::artist($r->user(),$label,$artist->id);
            $existing=$id===null?null:DB::table('videos')->where('id',$id)->where('artist_id',$artist->id)->lockForUpdate()->first();
            if($id!==null)abort_unless($existing,404);
            if($existing?->status==='held'&&!$label)abort(403);
            if($v['publish']&&(!$artist->published||!$artist->active))throw ValidationException::withMessages(['publish'=>'Publish the artist profile before publishing videos.']);
            if(DB::table('videos')->where('artist_id',$artist->id)->where('youtube_id',$youtube)->when($id,fn($q)=>$q->where('id','!=',$id))->exists())throw ValidationException::withMessages(['youtube'=>'This video is already in the artist catalog.']);
            $status=$v['publish']?'published':($label&&in_array($existing?->status,['published','held'],true)?'held':'draft');
            $data=['artist_id'=>$artist->id,'title'=>$v['title'],'youtube_id'=>$youtube,'description'=>$v['description']??null,'status'=>$status,'featured'=>$label?(bool)($v['featured']??false):($existing?->featured??false),'updated_at'=>now()];
            if($id===null)$record=DB::table('videos')->insertGetId($data+['created_at'=>now()]);
            else {DB::table('videos')->where('id',$id)->update($data);$record=$id;}
            DB::table('audit_events')->insert(['user_id'=>$r->user()->id,'event'=>'catalog.video_saved','details'=>json_encode(['record'=>$record,'status'=>$status]),'created_at'=>now()]);
        });
        return back()->with('status','Video saved.');
    }
    public function publicIndex(){
        return Inertia::render('Videos',['site'=>Setting::read('site',[]),'videos'=>PublicVideo::query()->orderByDesc('v.updated_at')->paginate(12)]);
    }
}
