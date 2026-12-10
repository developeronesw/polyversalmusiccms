<?php
namespace App\Http\Controllers;
use App\Jobs\ProcessTrack;
use App\Models\Setting;
use App\Services\CatalogAccess;
use App\Services\MediaStorage;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
class TrackController
{
    private function release(Request $r,int $id): object
    {
        $release=DB::table('releases')->where('id',$id)->first();
        abort_unless($release,404);
        CatalogAccess::artist($r->user(),$r->is('admin/*'),$release->artist_id);
        return $release;
    }
    public function index(Request $r,int $id)
    {
        $release=$this->release($r,$id);
        $tracks=DB::table('tracks')->where('release_id',$id)->orderBy('position')->get(['id','title','position','duration_ms','preview_duration_ms','status','metadata','updated_at','processing_attempt','stream_id','download_cents','is_beat','license_terms']);
        foreach($tracks as $track){$track->metadata=json_decode($track->metadata??'{}',true,16,JSON_THROW_ON_ERROR);$track->retryable=$release->status==='draft'&&($track->status==='failed'||(in_array($track->status,['queued','processing'],true)&&\Illuminate\Support\Carbon::parse($track->updated_at)->lte(now()->subMinutes(15))));}
        $artist=DB::table('artists')->where('id',$release->artist_id)->first(['active','published']);
        $cover=DB::table('media_assets')->where('id',$release->artwork_id)->where('artist_id',$release->artist_id)->where('kind','artwork')->whereIn('mime',['image/jpeg','image/png','image/webp'])->exists();
        return Inertia::render('Tracks',['release'=>$release,'tracks'=>$tracks,'label'=>$r->is('admin/*'),'publicationReadiness'=>[
            'artistPublic'=>$artist&&(bool)$artist->active&&(bool)$artist->published,
            'coverAssigned'=>$cover,
            'dateReady'=>$release->release_date===null||$release->release_date<=now()->toDateString(),
        ]]);
    }
    public function upload(Request $r,int $id,MediaStorage $storage)
    {
        $release=$this->release($r,$id);
        abort_unless($release->status==='draft',409);
        $v=$r->validate(['title'=>'required|string|max:180','position'=>'required|integer|min:1|max:100','file'=>'required|file|max:51200|mimes:mp3,wav,flac,m4a,aac,ogg']);
        $file=$r->file('file');
        if(DB::table('tracks')->where('release_id',$id)->where('position',$v['position'])->exists())throw ValidationException::withMessages(['position'=>'This track number is already in use.']);
        $stream=fopen($file->getRealPath(),'rb');
        if(!$stream)throw ValidationException::withMessages(['file'=>'Unable to read file.']);
        try{$object=$storage->store($release->artist_id,$stream);}finally{if(is_resource($stream))fclose($stream);}
        $track=DB::transaction(function()use($r,$release,$v,$file,$object){
            $locked=DB::table('releases')->where('id',$release->id)->lockForUpdate()->first();
            abort_unless($locked&&$locked->status==='draft'&&$locked->artist_id===$release->artist_id,409);
            CatalogAccess::artist($r->user(),$r->is('admin/*'),$locked->artist_id);
            if(DB::table('tracks')->where('release_id',$release->id)->where('position',$v['position'])->exists())throw ValidationException::withMessages(['position'=>'This track number is already in use.']);
            $master=DB::table('media_assets')->insertGetId(['artist_id'=>$release->artist_id,'object_id'=>$object,'kind'=>'audio_master','mime'=>$file->getMimeType(),'filename'=>Str::limit(basename($file->getClientOriginalName()),250,''),'bytes'=>$file->getSize(),'created_at'=>now(),'updated_at'=>now()]);
            $track=DB::table('tracks')->insertGetId(['release_id'=>$release->id,'master_id'=>$master,'title'=>$v['title'],'position'=>$v['position'],'status'=>'queued','created_at'=>now(),'updated_at'=>now()]);
            DB::table('audit_events')->insert(['user_id'=>$r->user()->id,'event'=>'catalog.track_uploaded','details'=>json_encode(['record'=>$track]),'created_at'=>now()]);
            return $track;
        });
        try{ProcessTrack::dispatch($track);}catch(\Throwable $e){DB::table('tracks')->where('id',$track)->where('status','queued')->update(['status'=>'failed','updated_at'=>now()]);return back()->with('status','Track stored, but processing could not start.');}
        return back()->with('status','Track uploaded for audio processing.');
    }
    public function importAlbum(Request $r,int $id,MediaStorage $storage,\App\Services\AlbumArchive $archive)
    {
        $release=$this->release($r,$id);
        return $this->ingestAlbum($r,$release,$release->artist_id,null,$storage,$archive);
    }
    public function createAlbum(Request $r,MediaStorage $storage,\App\Services\AlbumArchive $archive)
    {
        $v=$r->validate(['artist_id'=>'required|integer|min:1','title'=>'nullable|string|max:180','kind'=>'required|in:album,ep,single','archive'=>'required|file|max:81920|mimes:zip']);
        $artist=CatalogAccess::artist($r->user(),$r->is('admin/*'),(int)$v['artist_id']);
        $title=trim($v['title']??'');
        if($title==='')$title=mb_substr(trim(pathinfo($r->file('archive')->getClientOriginalName(),PATHINFO_FILENAME)),0,180);
        if($title==='')$title='Untitled release';
        return $this->ingestAlbum($r,null,$artist->id,['title'=>$title,'kind'=>$v['kind']],$storage,$archive);
    }
    private function ingestAlbum(Request $r,?object $release,int $artistId,?array $newRelease,MediaStorage $storage,\App\Services\AlbumArchive $archive)
    {
        if($release)abort_unless($release->status==='draft',409);
        if($release&&DB::table('tracks')->where('release_id',$release->id)->exists())throw ValidationException::withMessages(['archive'=>'Import into an empty release draft.']);
        $r->validate(['archive'=>'required|file|max:81920|mimes:zip']);
        $file=$r->file('archive');
        $stored=[];$stage='archive_read';
        try {
            $archive->read($file->getRealPath(),function($stream,$name,$mime,$size,$title)use($storage,$artistId,&$stored,&$stage){
                $stage='media_write';
                $object=$storage->store($artistId,$stream);
                $stored[]=['object_id'=>$object,'filename'=>$name,'mime'=>$mime,'bytes'=>$size,'title'=>$title];
                $stage='archive_read';
            });
            $stage='database_transaction';
            [$releaseId,$ids]=DB::transaction(function()use($r,$release,$stored,$artistId,$newRelease){
                CatalogAccess::artist($r->user(),$r->is('admin/*'),$artistId);
                if(!$release){
                    // Serialize draft creation for this artist; random suffix avoids URL collisions.
                    DB::table('artists')->where('id',$artistId)->lockForUpdate()->first();
                    $slug=Str::limit(Str::slug($newRelease['title'])?:'release',160,'').'-'.Str::lower(Str::random(12));
                    $newId=DB::table('releases')->insertGetId(['artist_id'=>$artistId,'title'=>$newRelease['title'],'slug'=>$slug,'kind'=>$newRelease['kind'],'status'=>'draft','created_at'=>now(),'updated_at'=>now()]);
                    $release=DB::table('releases')->where('id',$newId)->first();
                }
                $locked=DB::table('releases')->where('id',$release->id)->lockForUpdate()->first();
                abort_unless($locked&&$locked->status==='draft'&&$locked->artist_id===$release->artist_id,409);
                CatalogAccess::artist($r->user(),$r->is('admin/*'),$locked->artist_id);
                if(DB::table('tracks')->where('release_id',$release->id)->exists())throw ValidationException::withMessages(['archive'=>'Import into an empty release draft.']);
                if($locked->kind==='single'&&count($stored)!==1)throw ValidationException::withMessages(['archive'=>'A single must contain exactly one track.']);
                $ids=[];
                foreach($stored as $i=>$entry){
                    $master=DB::table('media_assets')->insertGetId(['artist_id'=>$release->artist_id,'object_id'=>$entry['object_id'],'kind'=>'audio_master','mime'=>$entry['mime'],'filename'=>$entry['filename'],'bytes'=>$entry['bytes'],'created_at'=>now(),'updated_at'=>now()]);
                    $ids[]=DB::table('tracks')->insertGetId(['release_id'=>$release->id,'master_id'=>$master,'title'=>$entry['title'],'position'=>$i+1,'status'=>'queued','created_at'=>now(),'updated_at'=>now()]);
                }
                DB::table('audit_events')->insert(['user_id'=>$r->user()->id,'event'=>'catalog.album_imported','details'=>json_encode(['release'=>$release->id,'tracks'=>count($ids)]),'created_at'=>now()]);
                return [$release->id,$ids];
            });
        }catch(\Throwable $e){
            // Best-effort compensation; do not delete an object if a record was actually committed.
            foreach($stored as $entry){
                try{
                    if(!DB::table('media_assets')->where('artist_id',$artistId)->where('object_id',$entry['object_id'])->exists())$storage->discardUncommitted($artistId,$entry['object_id']);
                }catch(\Throwable $cleanup){\Illuminate\Support\Facades\Log::warning('Album import object cleanup deferred',['artist_id'=>$artistId]);}
            }
            if($e instanceof \InvalidArgumentException)throw ValidationException::withMessages(['archive'=>$e->getMessage()]);
            if($e instanceof ValidationException)throw $e;
            // Avoid exception messages, request data and stack traces containing credentials or private paths.
            \Illuminate\Support\Facades\Log::warning('Album import unexpected failure',['artist_id'=>$artistId,'stage'=>$stage,'exception'=>get_class($e)]);
            throw ValidationException::withMessages(['archive'=>'Album import could not be completed. Check storage and archive limits.']);
        }
        $failed=0;
        foreach($ids as $track){
            try{ProcessTrack::dispatch($track);}
            catch(\Throwable $e){DB::table('tracks')->where('id',$track)->where('status','queued')->update(['status'=>'failed','updated_at'=>now()]);$failed++;}
        }
        return ($newRelease?redirect(($r->is('admin/*')?'/admin':'/artist').'/catalog/releases/'.$releaseId.'/tracks'):back())->with('status',count($ids).' tracks imported. '.($failed?$failed.' could not start processing.':'Audio processing queued.'));
    }
    public function buildStream(Request $r,int $id,int $trackId){
        $release=$this->release($r,$id);
        $track=DB::table('tracks')->where('release_id',$release->id)->where('id',$trackId)->where('status','ready')->first();
        abort_unless($track,404);
        if(!$track->stream_id)\App\Jobs\BuildStream::dispatch($trackId);
        return back()->with('status','Full streaming preparation queued.');
    }
    public function pricing(Request $r,int $id){
        $release=$this->release($r,$id);
        $v=$r->validate(['download_cents'=>'nullable|integer|min:1|max:100000','stream_pass'=>'required|boolean','tracks'=>'present|array|max:100','tracks.*'=>'array:id,download_cents,is_beat,license_terms','tracks.*.id'=>'required|integer|distinct','tracks.*.download_cents'=>'nullable|integer|min:1|max:100000','tracks.*.is_beat'=>'required|boolean','tracks.*.license_terms'=>'nullable|string|max:10000']);
        DB::transaction(function()use($r,$release,$v){
            $locked=DB::table('releases')->where('id',$release->id)->lockForUpdate()->first();abort_unless($locked,404);
            CatalogAccess::artist($r->user(),$r->is('admin/*'),$locked->artist_id);
            foreach($v['tracks'] as $t){
                if($t['is_beat']&&!empty($t['download_cents'])&&trim($t['license_terms']??'')==='')throw ValidationException::withMessages(['tracks'=>'Beat sales require seller-provided licensing terms.']);
                abort_unless(DB::table('tracks')->where('release_id',$locked->id)->where('id',$t['id'])->update(['download_cents'=>$t['download_cents']??null,'is_beat'=>$t['is_beat'],'license_terms'=>$t['is_beat']?($t['license_terms']??null):null]),404);
            }
            DB::table('releases')->where('id',$locked->id)->update(['download_cents'=>$v['download_cents']??null,'stream_pass'=>$v['stream_pass'],'updated_at'=>now()]);
        });
        return back()->with('status','Music pricing saved.');
    }
    public function retry(Request $r,int $id,int $trackId)
    {
        $release=$this->release($r,$id);
        $attempt=DB::transaction(function()use($r,$release,$trackId){
            $locked=DB::table('releases')->where('id',$release->id)->lockForUpdate()->first();
            abort_unless($locked&&$locked->status==='draft',409);
            CatalogAccess::artist($r->user(),$r->is('admin/*'),$locked->artist_id);
            $track=DB::table('tracks')->where('release_id',$locked->id)->where('id',$trackId)->lockForUpdate()->first();
            abort_unless($track,404);
            $stale=in_array($track->status,['queued','processing'],true)&&\Illuminate\Support\Carbon::parse($track->updated_at)->lte(now()->subMinutes(15));
            if($track->status!=='failed'&&!$stale)throw ValidationException::withMessages(['retry'=>'Only failed or interrupted draft tracks can be retried.']);
            if($track->processing_attempt>=20)throw ValidationException::withMessages(['retry'=>'Retry limit reached. Contact the label administrator.']);
            $attempt=$track->processing_attempt+1;
            DB::table('tracks')->where('id',$trackId)->update(['status'=>'queued','processing_attempt'=>$attempt,'updated_at'=>now()]);
            DB::table('audit_events')->insert(['user_id'=>$r->user()->id,'event'=>'catalog.track_retried','details'=>json_encode(['record'=>$trackId,'attempt'=>$attempt]),'created_at'=>now()]);
            return $attempt;
        });
        try{ProcessTrack::dispatch($trackId,$attempt);}
        catch(\Throwable $e){DB::table('tracks')->where('id',$trackId)->where('processing_attempt',$attempt)->where('status','queued')->update(['status'=>'failed','updated_at'=>now()]);return back()->with('status','Worker unavailable. Retry after checking the queue.');}
        return back()->with('status','Track queued again. Original recording preserved.');
    }
    public function applyMetadata(Request $r,int $id)
    {
        $release=$this->release($r,$id);
        $v=$r->validate(['confirmed'=>'required|accepted','album_title'=>'required|boolean']);
        DB::transaction(function()use($r,$release,$v){
            $locked=DB::table('releases')->where('id',$release->id)->lockForUpdate()->first();
            abort_unless($locked&&$locked->status==='draft',409);
            CatalogAccess::artist($r->user(),$r->is('admin/*'),$locked->artist_id);
            $tracks=DB::table('tracks')->where('release_id',$locked->id)->orderBy('position')->lockForUpdate()->get();
            if($tracks->isEmpty()||$tracks->contains(fn($t)=>$t->status!=='ready'))throw ValidationException::withMessages(['confirmed'=>'Wait until every track is ready.']);
            $plan=\App\Services\TrackMetadata::plan($tracks);
            // Temporary positions avoid unique-index collisions while swapping track numbers.
            if($plan['reorder'])DB::table('tracks')->where('release_id',$locked->id)->update(['position'=>DB::raw('position + 1000')]);
            foreach($plan['tracks'] as $entry)DB::table('tracks')->where('id',$entry['id'])->update(['title'=>$entry['title'],'position'=>$entry['position'],'updated_at'=>now()]);
            if($v['album_title']&&$plan['album'])DB::table('releases')->where('id',$locked->id)->update(['title'=>$plan['album'],'updated_at'=>now()]);
            DB::table('audit_events')->insert(['user_id'=>$r->user()->id,'event'=>'catalog.metadata_applied','details'=>json_encode(['record'=>$locked->id,'reordered'=>$plan['reorder']]),'created_at'=>now()]);
        });
        return back()->with('status','Embedded metadata applied. Artist assignment and existing cover preserved.');
    }
    public function publication(Request $r,int $id,MediaStorage $storage)
    {
        $release=$this->release($r,$id);
        $label=$r->is('admin/*');
        $v=$r->validate(['action'=>'required|in:publish,unpublish,restore_draft','rights'=>'exclude_unless:action,publish|required|accepted']);
        DB::transaction(function()use($r,$release,$label,$v,$storage){
            $locked=DB::table('releases')->where('id',$release->id)->lockForUpdate()->first();
            abort_unless($locked,404);
            $artist=CatalogAccess::artist($r->user(),$label,$locked->artist_id);
            if($v['action']==='publish'){
                if($locked->status!=='draft'||!$artist->active||!$artist->published)throw ValidationException::withMessages(['action'=>'Only a draft belonging to an active public artist can be published.']);
                if($locked->release_date!==null&&$locked->release_date>now()->toDateString())throw ValidationException::withMessages(['action'=>'The release date is in the future.']);
                $cover=DB::table('media_assets')->where('id',$locked->artwork_id)->where('artist_id',$artist->id)->where('kind','artwork')->whereIn('mime',['image/jpeg','image/png','image/webp'])->first();
                if(!$cover||!$storage->exists($artist->id,$cover->object_id))throw ValidationException::withMessages(['action'=>'Add release cover artwork before publishing.']);
                $tracks=DB::table('tracks')->where('release_id',$locked->id)->orderBy('position')->lockForUpdate()->get();
                if($tracks->isEmpty()||($locked->kind==='single'&&$tracks->count()!==1))throw ValidationException::withMessages(['action'=>'Add tracks before publishing. A single must have exactly one track.']);
                foreach($tracks as $index=>$t){
                    if($t->position!==$index+1||$t->status!=='ready'||$t->preview_duration_ms<1||$t->preview_duration_ms>45000||!$t->duration_ms)throw ValidationException::withMessages(['action'=>'Every track must be ready with consecutive track numbers and a valid preview.']);
                    $preview=DB::table('media_assets')->where('id',$t->preview_id)->where('artist_id',$artist->id)->where('kind','audio_preview')->where('mime','audio/mpeg')->whereBetween('bytes',[1,1000000])->first();
                    $master=DB::table('media_assets')->where('id',$t->master_id)->where('artist_id',$artist->id)->where('kind','audio_master')->first();
                    if(!$preview||!$master||!$storage->exists($artist->id,$preview->object_id)||!$storage->exists($artist->id,$master->object_id))throw ValidationException::withMessages(['action'=>'A track or its processed preview is missing.']);
                }
                $status='published';
            }elseif($v['action']==='restore_draft'){
                abort_unless($label,403);
                if($locked->status!=='held')throw ValidationException::withMessages(['action'=>'This release is not on label hold.']);
                $status='draft';
            }else{
                if($locked->status!=='published')throw ValidationException::withMessages(['action'=>'Only a published release can be removed.']);
                // A label takedown cannot be undone by an artist. Only label administration can restore it.
                $status=$label?'held':'draft';
            }
            DB::table('releases')->where('id',$locked->id)->update(['status'=>$status,'updated_at'=>now()]);
            DB::table('audit_events')->insert(['user_id'=>$r->user()->id,'event'=>'catalog.release_'.$status,'details'=>json_encode(['record'=>$locked->id,'rights_confirmed'=>$v['action']==='publish']), 'created_at'=>now()]);
        });
        return back()->with('status','Release publication status updated.');
    }
    public function preview(Request $r,int $id,int $trackId,MediaStorage $storage)
    {
        $release=$this->release($r,$id);
        $asset=DB::table('tracks as t')->join('media_assets as m','m.id','=','t.preview_id')->where('t.id',$trackId)->where('t.release_id',$release->id)->where('t.status','ready')->where('m.artist_id',$release->artist_id)->where('m.kind','audio_preview')->where('m.mime','audio/mpeg')->select('m.*')->first();
        abort_unless($asset,404);
        $stream=$storage->read($asset->artist_id,$asset->object_id);
        return response()->stream(function()use($stream){try{fpassthru($stream);}finally{fclose($stream);}},200,['Content-Type'=>'audio/mpeg','Content-Length'=>(string)$asset->bytes,'Cache-Control'=>'private, no-store','X-Content-Type-Options'=>'nosniff']);
    }
}
