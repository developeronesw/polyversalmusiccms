<?php
namespace App\Services;
use Symfony\Component\Process\Process;
use RuntimeException;
final class AudioProcessor
{
    private const FORMATS='mp3,wav,flac,mov,aac,ogg';
    private function probe(string $path): array
    {
        $p=new Process(['ffprobe','-v','error','-protocol_whitelist','file','-format_whitelist',self::FORMATS,'-show_entries','format=duration:format_tags=title,artist,album,track:stream=index,codec_type,codec_name:stream_disposition=attached_pic','-of','json',$path]);
        $p->setTimeout(12)->mustRun();
        $data=json_decode($p->getOutput(),true,16,JSON_THROW_ON_ERROR);
        $duration=(float)($data['format']['duration']??0);
        if (!is_finite($duration)||$duration<=0||$duration>3600||!in_array('audio',array_column($data['streams']??[],'codec_type'),true)) throw new RuntimeException('Unsupported audio or duration.');
        $tags=[];
        foreach(($data['format']['tags']??[]) as $key=>$value) {
            $key=strtolower($key);
            if(in_array($key,['title','artist','album','track'],true)&&is_string($value)) $tags[$key]=mb_substr($value,0,250);
        }
        $cover=null;
        foreach($data['streams']??[] as $s){
            if(($s['disposition']['attached_pic']??0)===1&&in_array($s['codec_name']??'',['mjpeg','png'],true)&&isset($s['index'])&&is_int($s['index'])&&$s['index']>=0){
                $cover=['index'=>$s['index'],'extension'=>$s['codec_name']==='png'?'png':'jpg'];break;
            }
        }
        return ['duration_ms'=>(int)round($duration*1000),'tags'=>$tags,'cover'=>$cover];
    }
    public function preview(string $input,string $output): array
    {
        $info=$this->probe($input);
        // Physical derivative, never a client-side timer or a link to the master.
        // Leave a small encoder-padding margin so the resulting MP3 stays within 45 seconds.
        $seconds=min(44.90,$info['duration_ms']/1000);
        $p=new Process(['ffmpeg','-nostdin','-v','error','-protocol_whitelist','file','-format_whitelist',self::FORMATS,'-threads','1','-i',$input,'-map','0:a:0','-vn','-sn','-dn','-map_metadata','-1','-map_chapters','-1','-t',number_format($seconds,3,'.',''),'-c:a','libmp3lame','-b:a','128k','-ar','44100','-ac','2','-threads','1','-f','mp3','-y',$output]);
        $p->setTimeout(40)->mustRun();
        $preview=$this->probe($output);
        if ($preview['duration_ms']>45000||filesize($output)>1000000) throw new RuntimeException('Preview exceeds allowed limit.');
        return $info+['preview_duration_ms'=>$preview['duration_ms'],'waveform'=>$this->waveform($output)];
    }
    /** Compute actual peak envelope of the derivative, not the private full-length recording. */
    private function waveform(string $path): array
    {
        $p=new Process(['ffmpeg','-nostdin','-v','error','-protocol_whitelist','file','-format_whitelist','mp3','-threads','1','-i',$path,'-map','0:a:0','-t','45','-ac','1','-ar','8000','-c:a','pcm_s16le','-f','s16le','pipe:1']);
        $p->setTimeout(5)->mustRun();
        $pcm=$p->getOutput();$samples=intdiv(strlen($pcm),2);
        if($samples<1||$samples>360000)throw new RuntimeException('Invalid waveform size.');
        $peaks=array_fill(0,100,0);
        for($i=0;$i<$samples;$i++){
            $v=ord($pcm[$i*2])|(ord($pcm[$i*2+1])<<8);
            if($v>=32768)$v-=65536;
            $bin=min(99,intdiv($i*100,$samples));$peaks[$bin]=max($peaks[$bin],abs($v));
        }
        $max=max(1,max($peaks));
        return array_map(fn($v)=>round($v/$max,3),$peaks);
    }
    /** Copy one embedded raster cover without decoding arbitrary video frames. Optional on failure. */
    public function embeddedCover(string $input,string $dir,?array $cover): ?array
    {
        if(!$cover)return null;
        $output=$dir.'/cover.'.$cover['extension'];
        try{
            $p=new Process(['ffmpeg','-nostdin','-v','error','-protocol_whitelist','file','-format_whitelist',self::FORMATS,'-threads','1','-i',$input,'-map','0:'.$cover['index'],'-c:v','copy','-frames:v','1','-fs','4194305','-f','image2','-update','1','-y',$output]);
            $p->setTimeout(6)->mustRun();
            $size=is_file($output)?filesize($output):0;
            if(!$size||$size>4194304)return null;
            $image=@getimagesize($output);
            if(!$image||$image[0]<1||$image[1]<1||$image[0]>4096||$image[1]>4096||!in_array($image['mime'],['image/jpeg','image/png'],true))return null;
            return ['path'=>$output,'mime'=>$image['mime'],'bytes'=>$size,'filename'=>'embedded-cover.'.$cover['extension']];
        }catch(\Throwable $e){return null;}
    }
}
