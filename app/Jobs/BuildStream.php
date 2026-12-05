<?php
namespace App\Jobs;
use App\Services\MediaStorage;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Symfony\Component\Process\Process;
use RuntimeException;
final class BuildStream implements ShouldQueue,\Illuminate\Contracts\Queue\ShouldBeUnique{
    use Queueable;
    public int $tries=1;public int $timeout=80;public bool $failOnTimeout=true;
    public int $uniqueFor=600;
    public function __construct(public int $trackId){}
    public function uniqueId():string{return (string)$this->trackId;}
    public function handle(MediaStorage $storage):void{
        $t=DB::table('tracks as t')->join('releases as r','r.id','=','t.release_id')->join('media_assets as m','m.id','=','t.master_id')->where('t.id',$this->trackId)->where('t.status','ready')->whereNull('t.stream_id')->where('m.kind','audio_master')->whereColumn('m.artist_id','r.artist_id')->first(['t.id','t.duration_ms','r.artist_id','m.object_id']);
        if(!$t)return;
        $dir=storage_path('app/private/stream-'.bin2hex(random_bytes(16)));$object=null;
        if(!mkdir($dir,0700,true))throw new RuntimeException('Stream workspace unavailable.');
        try{
            $input=$dir.'/source';$output=$dir.'/stream.mp3';$src=$storage->read($t->artist_id,$t->object_id);
            try{$dest=fopen($input,'xb');if(!$dest)throw new RuntimeException('Stream input unavailable.');try{$n=stream_copy_to_stream($src,$dest,52428801);}finally{fclose($dest);}if(!$n||$n>52428800)throw new RuntimeException('Source size invalid.');}finally{fclose($src);}
            $p=new Process(['ffmpeg','-nostdin','-v','error','-protocol_whitelist','file','-format_whitelist','mp3,wav,flac,mov,aac,ogg','-threads','1','-i',$input,'-map','0:a:0','-vn','-sn','-dn','-map_metadata','-1','-map_chapters','-1','-c:a','libmp3lame','-b:a','192k','-ar','44100','-ac','2','-threads','1','-f','mp3','-fs','90000001','-y',$output]);
            $p->setTimeout(55)->mustRun();
            $size=filesize($output);if(!$size||$size>90000000)throw new RuntimeException('Stream derivative invalid.');
            $probe=new Process(['ffprobe','-v','error','-protocol_whitelist','file','-show_entries','format=duration','-of','json',$output]);$probe->setTimeout(5)->mustRun();
            $duration=(float)(json_decode($probe->getOutput(),true)['format']['duration']??0);
            if(!is_finite($duration)||abs($duration*1000-$t->duration_ms)>1000)throw new RuntimeException('Stream duration mismatch.');
            $src=fopen($output,'rb');try{$object=$storage->store($t->artist_id,$src);}finally{if(is_resource($src))fclose($src);}
            DB::transaction(function()use($t,$object,$size){
                $row=DB::table('tracks')->where('id',$t->id)->lockForUpdate()->first();
                if(!$row||$row->stream_id!==null||$row->status!=='ready')return;
                $id=DB::table('media_assets')->insertGetId(['artist_id'=>$t->artist_id,'object_id'=>$object,'kind'=>'audio_stream','mime'=>'audio/mpeg','filename'=>'stream.mp3','bytes'=>$size,'created_at'=>now(),'updated_at'=>now()]);
                DB::table('tracks')->where('id',$t->id)->update(['stream_id'=>$id,'updated_at'=>now()]);
            });
        }catch(\Throwable $e){throw new RuntimeException('Full streaming derivative generation failed.');}
        finally{
            if($object)try{if(!DB::table('media_assets')->where('artist_id',$t->artist_id)->where('object_id',$object)->exists())$storage->discardUncommitted($t->artist_id,$object);}catch(\Throwable $e){\Illuminate\Support\Facades\Log::warning('Stream cleanup deferred.');}
            File::deleteDirectory($dir);
        }
    }
}
