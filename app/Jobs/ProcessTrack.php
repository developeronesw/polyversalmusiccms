<?php
namespace App\Jobs;
use App\Services\AudioProcessor;
use App\Services\MediaStorage;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use RuntimeException;
final class ProcessTrack implements ShouldQueue
{
    use Queueable;
    public int $tries=1;
    public int $timeout=80;
    public bool $failOnTimeout=true;
    public function __construct(public int $trackId){}
    public function handle(MediaStorage $storage,AudioProcessor $processor): void
    {
        if (!DB::table('tracks')->where('id',$this->trackId)->where('status','queued')->update(['status'=>'processing','updated_at'=>now()])) return;
        $dir=null; $stage='source_lookup';
        try {
            $track=DB::table('tracks as t')->join('releases as r','r.id','=','t.release_id')->join('media_assets as m','m.id','=','t.master_id')->where('t.id',$this->trackId)->whereColumn('m.artist_id','r.artist_id')->where('m.kind','audio_master')->select('t.*','r.artist_id','m.object_id')->first();
            if(!$track)throw new RuntimeException('Missing source.');
            $stage='temporary_storage';
            $dir=storage_path('app/private/audio-'.bin2hex(random_bytes(16)));
            if(!mkdir($dir,0700,true))throw new RuntimeException('Temporary storage unavailable.');
            $in=$dir.'/source';$out=$dir.'/preview.mp3';
            $stage='source_read';
            $source=$storage->read($track->artist_id,$track->object_id);
            try{
                $dest=fopen($in,'xb');if(!$dest)throw new RuntimeException('Temporary file unavailable.');
                try{$bytes=stream_copy_to_stream($source,$dest,52428801);}finally{fclose($dest);}
                if($bytes===false||$bytes<1||$bytes>52428800)throw new RuntimeException('Invalid source size.');
            }finally{fclose($source);}
            $stage='audio_conversion';
            $info=$processor->preview($in,$out);
            $stage='preview_storage';
            $stream=fopen($out,'rb');if(!$stream)throw new RuntimeException('Preview unavailable.');
            try{$object=$storage->store($track->artist_id,$stream);}finally{if(is_resource($stream))fclose($stream);}
            $cover=null;
            if(!DB::table('releases')->where('id',$track->release_id)->whereNotNull('artwork_id')->exists())$cover=$processor->embeddedCover($in,$dir,$info['cover']);
            $stage='database_commit';
            DB::transaction(function()use($track,$info,$object,$out,$cover,$storage){
                $release=DB::table('releases')->where('id',$track->release_id)->lockForUpdate()->first();
                if(!$release)throw new RuntimeException('Release unavailable.');
                if($cover&&$release->status==='draft'&&$release->artwork_id===null){
                    $picture=fopen($cover['path'],'rb');
                    if($picture){
                        try{$coverObject=$storage->store($track->artist_id,$picture);}finally{if(is_resource($picture))fclose($picture);}
                        $art=DB::table('media_assets')->insertGetId(['artist_id'=>$track->artist_id,'object_id'=>$coverObject,'kind'=>'artwork','mime'=>$cover['mime'],'filename'=>$cover['filename'],'bytes'=>$cover['bytes'],'created_at'=>now(),'updated_at'=>now()]);
                        DB::table('releases')->where('id',$release->id)->update(['artwork_id'=>$art,'updated_at'=>now()]);
                    }
                }
                $id=DB::table('media_assets')->insertGetId(['artist_id'=>$track->artist_id,'object_id'=>$object,'kind'=>'audio_preview','mime'=>'audio/mpeg','filename'=>'preview.mp3','bytes'=>filesize($out),'created_at'=>now(),'updated_at'=>now()]);
                DB::table('tracks')->where('id',$track->id)->update(['preview_id'=>$id,'duration_ms'=>$info['duration_ms'],'preview_duration_ms'=>$info['preview_duration_ms'],'metadata'=>json_encode($info['tags'],JSON_THROW_ON_ERROR),'waveform'=>json_encode($info['waveform'],JSON_THROW_ON_ERROR),'status'=>'ready','updated_at'=>now()]);
            });
        }catch(\Throwable $e){
            // Do not expose FFmpeg output, private filenames, or credentials in public job state.
            $this->failed($e);
            throw new RuntimeException('Audio processing failed at '.$stage.' ('.class_basename($e).').');
        }finally{if($dir!==null&&is_dir($dir))File::deleteDirectory($dir);}
    }
    public function failed(?\Throwable $e): void
    {
        DB::table('tracks')->where('id',$this->trackId)->whereIn('status',['queued','processing'])->update(['status'=>'failed','updated_at'=>now()]);
    }
}
