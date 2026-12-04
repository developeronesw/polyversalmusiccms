<?php
namespace App\Services;
use Symfony\Component\Process\Process;
use RuntimeException;
final class AudioProcessor
{
    private const FORMATS='mp3,wav,flac,mov,aac,ogg';
    private function probe(string $path): array
    {
        $p=new Process(['ffprobe','-v','error','-protocol_whitelist','file','-format_whitelist',self::FORMATS,'-show_entries','format=duration:format_tags=title,artist,album,track:stream=codec_type','-of','json',$path]);
        $p->setTimeout(12)->mustRun();
        $data=json_decode($p->getOutput(),true,16,JSON_THROW_ON_ERROR);
        $duration=(float)($data['format']['duration']??0);
        if (!is_finite($duration)||$duration<=0||$duration>3600||!in_array('audio',array_column($data['streams']??[],'codec_type'),true)) throw new RuntimeException('Unsupported audio or duration.');
        $tags=[];
        foreach(($data['format']['tags']??[]) as $key=>$value) {
            $key=strtolower($key);
            if(in_array($key,['title','artist','album','track'],true)&&is_string($value)) $tags[$key]=mb_substr($value,0,250);
        }
        return ['duration_ms'=>(int)round($duration*1000),'tags'=>$tags];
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
        return $info+['preview_duration_ms'=>$preview['duration_ms']];
    }
}
