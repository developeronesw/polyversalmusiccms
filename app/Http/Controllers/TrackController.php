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
        $tracks=DB::table('tracks')->where('release_id',$id)->orderBy('position')->get(['id','title','position','duration_ms','preview_duration_ms','status']);
        return Inertia::render('Tracks',['release'=>$release,'tracks'=>$tracks,'label'=>$r->is('admin/*')]);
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
            abort_unless($locked&&$locked->status==='draft',409);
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
        abort_unless($release->status==='draft',409);
        if(DB::table('tracks')->where('release_id',$id)->exists())throw ValidationException::withMessages(['archive'=>'Import into an empty release draft.']);
        $r->validate(['archive'=>'required|file|max:81920|mimes:zip']);
        $file=$r->file('archive');
        $stored=[];
        try {
            $archive->read($file->getRealPath(),function($stream,$name,$mime,$size,$title)use($storage,$release,&$stored){
                $object=$storage->store($release->artist_id,$stream);
                $stored[]=['object_id'=>$object,'filename'=>$name,'mime'=>$mime,'bytes'=>$size,'title'=>$title];
            });
            $ids=DB::transaction(function()use($r,$release,$stored){
                $locked=DB::table('releases')->where('id',$release->id)->lockForUpdate()->first();
                abort_unless($locked&&$locked->status==='draft'&&$locked->artist_id===$release->artist_id,409);
                CatalogAccess::artist($r->user(),$r->is('admin/*'),$locked->artist_id);
                if(DB::table('tracks')->where('release_id',$release->id)->exists())throw ValidationException::withMessages(['archive'=>'Import into an empty release draft.']);
                $ids=[];
                foreach($stored as $i=>$entry){
                    $master=DB::table('media_assets')->insertGetId(['artist_id'=>$release->artist_id,'object_id'=>$entry['object_id'],'kind'=>'audio_master','mime'=>$entry['mime'],'filename'=>$entry['filename'],'bytes'=>$entry['bytes'],'created_at'=>now(),'updated_at'=>now()]);
                    $ids[]=DB::table('tracks')->insertGetId(['release_id'=>$release->id,'master_id'=>$master,'title'=>$entry['title'],'position'=>$i+1,'status'=>'queued','created_at'=>now(),'updated_at'=>now()]);
                }
                DB::table('audit_events')->insert(['user_id'=>$r->user()->id,'event'=>'catalog.album_imported','details'=>json_encode(['release'=>$release->id,'tracks'=>count($ids)]),'created_at'=>now()]);
                return $ids;
            });
        }catch(\Throwable $e){
            // Best-effort compensation; do not delete an object if a record was actually committed.
            foreach($stored as $entry){
                try{
                    if(!DB::table('media_assets')->where('artist_id',$release->artist_id)->where('object_id',$entry['object_id'])->exists())$storage->discardUncommitted($release->artist_id,$entry['object_id']);
                }catch(\Throwable $cleanup){\Illuminate\Support\Facades\Log::warning('Album import object cleanup deferred',['artist_id'=>$release->artist_id]);}
            }
            if($e instanceof \InvalidArgumentException)throw ValidationException::withMessages(['archive'=>$e->getMessage()]);
            if($e instanceof ValidationException)throw $e;
            throw ValidationException::withMessages(['archive'=>'Album import could not be completed. Check storage and archive limits.']);
        }
        $failed=0;
        foreach($ids as $track){
            try{ProcessTrack::dispatch($track);}
            catch(\Throwable $e){DB::table('tracks')->where('id',$track)->where('status','queued')->update(['status'=>'failed','updated_at'=>now()]);$failed++;}
        }
        return back()->with('status',count($ids).' tracks imported. '.($failed?$failed.' could not start processing.':'Audio processing queued.'));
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
