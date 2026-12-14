<?php
namespace App\Http\Controllers;
use App\Models\Setting;
use App\Models\User;
use App\Services\CatalogAccess;
use App\Services\MediaStorage;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;

class CatalogController
{
    private function label(Request $r): bool { return $r->is('admin/*'); }
    private function audit(Request $r,string $event,int $id): void {
        DB::table('audit_events')->insert(['user_id'=>$r->user()->id,'event'=>$event,'details'=>json_encode(['record'=>$id],JSON_THROW_ON_ERROR),'created_at'=>now()]);
    }
    public function index(Request $r) {
        $label=$this->label($r);
        $artists=CatalogAccess::artists($r->user(),$label)->orderBy('name')->paginate(30)->withQueryString();
        $ids=$artists->getCollection()->pluck('id');
        $releases=DB::table('releases')->whereIn('artist_id',$ids)->orderByDesc('id')->paginate(30,['*'],'release_page')->withQueryString();
        $assets=DB::table('media_assets')->whereIn('artist_id',$ids)->orderByDesc('id')->paginate(30,['id','artist_id','kind','mime','filename','bytes','created_at'],'media_page')->withQueryString();
        // Only the label roster needs the additional aggregates. Never expand artist portal scope.
        $roster=null;
        if ($label && $r->query('view','artists')==='artists') {
            $scope=CatalogAccess::artists($r->user(),true);
            $now=now()->startOfMonth();
            $catalog=DB::table('releases')->whereIn('artist_id',(clone $scope)->select('id'));
            $visible=(clone $scope)->where('active',true)->where('published',true)->count();
            $roster=[
                'visible'=>$visible,
                'draft'=>(clone $scope)->where('active',true)->where('published',false)->count(),
                'monthly'=>(clone $catalog)->where('release_date','>=',$now)->where('release_date','<',$now->copy()->addMonth())->count(),
                'releases'=>(clone $catalog)->whereIn('artist_id',$ids)->groupBy('artist_id')->selectRaw('artist_id, count(*) as n')->pluck('n','artist_id'),
                'media'=>DB::table('media_assets')->whereIn('artist_id',$ids)->groupBy('artist_id')->selectRaw('artist_id, count(*) as n')->pluck('n','artist_id'),
                'cases'=>null,
            ];
            $user=$r->user();
            if ($user->role==='owner' && config('polyversal.label_alpha') && $user->hasVerifiedEmail() && $user->mfa_secret && $r->session()->get('mfa_verified')===[$user->id,$user->mfa_version]) {
                \App\Services\LabelSecurity::owner($r);
                $cases=DB::table('artist_cases')->whereIn('artist_id',$ids)->get(['id','artist_id','status','kind']);
                $documents=DB::table('legal_documents')->whereIn('case_id',$cases->pluck('id'))->get(['case_id','kind'])->groupBy('case_id');
                $roster['cases']=$cases->mapWithKeys(function($case) use ($documents) {
                    $required=$case->kind==='human'?['contract','id','w9']:['ownership'];
                    $received=$documents->get($case->id,collect())->pluck('kind')->all();
                    return [$case->artist_id=>['id'=>$case->id,'status'=>$case->status,'required'=>$required,'received'=>array_values(array_intersect($required,$received))]];
                });
            }
        }
        $page=Inertia::render('Catalog',['roster'=>$roster,'site'=>Setting::read('site',[]),'label'=>$label,'artists'=>$artists,'releases'=>$releases,'assets'=>$assets,'view'=>in_array($r->query('view'),['artists','releases','media'],true)?$r->query('view'):'artists']);
        return isset($roster['cases']) ? \App\Services\LabelSecurity::privatePage($page,$r) : $page;
    }
    public function saveArtist(Request $r,?int $id=null) {
        $label=$this->label($r); $user=$r->user();
        if ($id===null) abort_unless($label&&$user->hasAnyRole(['owner','administrator']),403);
        else CatalogAccess::artist($user,$label,$id);
        $v=$r->validate([
            'name'=>'required|string|max:120','slug'=>['required','string','max:140','regex:/^[a-z0-9]+(?:-[a-z0-9]+)*$/D',Rule::unique('artists','slug')->ignore($id)],
            'genre'=>'nullable|string|max:100','bio'=>'nullable|string|max:10000','artwork_id'=>'nullable|integer|min:1',
            'kind'=>'sometimes|in:human,ai','user_id'=>'nullable|integer|min:1','published'=>'sometimes|boolean','active'=>'sometimes|boolean',
        ]);
        if (!$label && array_intersect(array_keys($v),['kind','user_id','published','active'])) abort(403);
        if (!empty($v['artwork_id']) && ($id===null||!DB::table('media_assets')->where('id',$v['artwork_id'])->where('artist_id',$id)->where('kind','artwork')->exists())) throw ValidationException::withMessages(['artwork_id'=>'Choose artwork belonging to this artist.']);
        if ($label && !empty($v['user_id'])) {
            $account=User::find($v['user_id']);
            if (!$account||!$account->hasAnyRole(['owner','artist','producer'])) throw ValidationException::withMessages(['user_id'=>'Assign an existing authorized artist, producer or owner account.']);
        }
        // AI identities do not create a synthetic login account. Owner may be assigned to manage them.
        DB::transaction(function()use($r,$id,$v){
            if ($id===null) $id=DB::table('artists')->insertGetId($v+['created_at'=>now(),'updated_at'=>now()]);
            else {
                $current=DB::table('artists')->where('id',$id)->lockForUpdate()->first();abort_unless($current,404);
                $case=DB::table('artist_cases')->where('artist_id',$id)->first();
                if($case){
                    // Legal assignment and identity type cannot be bypassed through the general catalog form.
                    if(array_key_exists('user_id',$v)&&($v['user_id']===null?null:(int)$v['user_id'])!==($current->user_id===null?null:(int)$current->user_id))throw ValidationException::withMessages(['user_id'=>'Managed artist assignment is controlled by Legal Docs.']);
                    if(isset($v['kind'])&&$v['kind']!==$current->kind)throw ValidationException::withMessages(['kind'=>'Managed artist identity type is fixed by its legal case.']);
                    if(!empty($v['published'])&&$case->status!=='approved')throw ValidationException::withMessages(['published'=>'Complete legal review before publishing this artist.']);
                }
                DB::table('artists')->where('id',$id)->update($v+['updated_at'=>now()]);
            }
            $this->audit($r,'catalog.artist_saved',$id);
        });
        // The protected roster suppresses Referer. Use a fixed local destination for Inertia.
        if ($label && $r->header('X-Inertia')) {
            $query=['view'=>'artists'];
            $number=$r->integer('roster_page',1);
            if ($number>1) $query['page']=$number;
            return redirect('/admin/catalog?'.http_build_query($query),303)->with('status','Artist profile saved.');
        }
        return back()->with('status','Artist profile saved.');
    }
    public function uploadArtwork(Request $r,MediaStorage $storage) {
        $v=$r->validate(['artist_id'=>'required|integer|min:1','file'=>'required|image|mimes:jpg,jpeg,png,webp|max:4096|dimensions:max_width=4096,max_height=4096']);
        $artist=CatalogAccess::artist($r->user(),$this->label($r),(int)$v['artist_id']);
        $file=$r->file('file');
        $mime=$file->getMimeType();
        abort_unless(in_array($mime,['image/jpeg','image/png','image/webp'],true),422);
        $stream=fopen($file->getRealPath(),'rb');
        if (!$stream) throw ValidationException::withMessages(['file'=>'Unable to read upload.']);
        try { $object=$storage->store($artist->id,$stream); }
        finally { if(is_resource($stream)) fclose($stream); }
        DB::transaction(function()use($r,$artist,$file,$mime,$object){
            $id=DB::table('media_assets')->insertGetId(['artist_id'=>$artist->id,'object_id'=>$object,'kind'=>'artwork','mime'=>$mime,'filename'=>Str::limit(basename($file->getClientOriginalName()),250,''),'bytes'=>$file->getSize(),'created_at'=>now(),'updated_at'=>now()]);
            $this->audit($r,'catalog.artwork_uploaded',$id);
        });
        return back()->with('status','Artwork added to the Media Library.');
    }
    public function privateArtwork(Request $r,int $id,MediaStorage $storage) {
        $asset=DB::table('media_assets')->where('id',$id)->where('kind','artwork')->first();
        abort_unless($asset,404);
        CatalogAccess::artist($r->user(),$this->label($r),$asset->artist_id);
        return $this->streamArtwork($asset,$storage,false);
    }
    public function publicArtwork(int $id,MediaStorage $storage) {
        // Only artwork explicitly referenced by a published active artist is public.
        $asset=DB::table('media_assets as m')->join('artists as a','a.id','=','m.artist_id')->where('m.id',$id)->where('m.kind','artwork')->where('a.active',true)->where('a.published',true)->where(function($q){
            $q->whereColumn('a.artwork_id','m.id')->orWhereExists(function($sub){
                $sub->selectRaw('1')->from('releases as r')->whereColumn('r.artwork_id','m.id')->whereColumn('r.artist_id','a.id')->where('r.status','published')->where(fn($d)=>$d->whereNull('r.release_date')->orWhere('r.release_date','<=',now()->toDateString()));
            });
        })->select('m.*')->first();
        abort_unless($asset,404);
        return $this->streamArtwork($asset,$storage,true);
    }
    private function streamArtwork(object $asset,MediaStorage $storage,bool $public) {
        abort_unless(in_array($asset->mime,['image/jpeg','image/png','image/webp'],true),404);
        $stream=$storage->read($asset->artist_id,$asset->object_id);
        return response()->stream(function()use($stream){try{fpassthru($stream);}finally{fclose($stream);}},200,[
            'Content-Type'=>$asset->mime,'X-Content-Type-Options'=>'nosniff','Cache-Control'=>'private, no-store',
        ]);
    }
    public function saveRelease(Request $r,?int $id=null) {
        $v=$r->validate(['artist_id'=>'required|integer|min:1','title'=>'required|string|max:180','slug'=>['required','string','max:190','regex:/^[a-z0-9]+(?:-[a-z0-9]+)*$/D'],'kind'=>'required|in:album,ep,single','description'=>'nullable|string|max:10000','release_date'=>'nullable|date_format:Y-m-d','artwork_id'=>'nullable|integer|min:1']);
        $artist=CatalogAccess::artist($r->user(),$this->label($r),(int)$v['artist_id']);
        if ($id!==null) abort_unless(DB::table('releases')->where('id',$id)->where('artist_id',$artist->id)->where('status','draft')->exists(),404);
        if (!empty($v['artwork_id'])&&!DB::table('media_assets')->where('id',$v['artwork_id'])->where('artist_id',$artist->id)->where('kind','artwork')->exists()) throw ValidationException::withMessages(['artwork_id'=>'Choose artwork from this artist.']);
        if (DB::table('releases')->where('artist_id',$artist->id)->where('slug',$v['slug'])->when($id,fn($q)=>$q->where('id','!=',$id))->exists()) throw ValidationException::withMessages(['slug'=>'This artist already has a release with that slug.']);
        DB::transaction(function()use($r,$id,$v){
            if ($id===null) $id=DB::table('releases')->insertGetId($v+['status'=>'draft','created_at'=>now(),'updated_at'=>now()]);
            else {
                $locked=DB::table('releases')->where('id',$id)->lockForUpdate()->first();
                abort_unless($locked&&$locked->status==='draft'&&$locked->artist_id===(int)$v['artist_id'],409);
                CatalogAccess::artist($r->user(),$this->label($r),$locked->artist_id);
                DB::table('releases')->where('id',$id)->update($v+['updated_at'=>now()]);
            }
            $this->audit($r,'catalog.release_saved',$id);
        });
        return back()->with('status','Release draft saved.');
    }
}
