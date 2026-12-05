<?php
namespace App\Services;
use Illuminate\Http\Request;
final class MediaDelivery
{
    public static function respond(Request $r,MediaStorage $storage,object $asset,bool $download=false){
        $size=(int)$asset->bytes;abort_unless($size>0&&$size<=100000000,404);
        $headers=['Content-Type'=>$download?'application/octet-stream':'audio/mpeg','Cache-Control'=>'private, no-store','X-Content-Type-Options'=>'nosniff','Accept-Ranges'=>'bytes'];
        if($download)$headers['Content-Disposition']='attachment; filename="track-'.$asset->id.'.'.(match($asset->mime){'audio/mpeg','audio/mp3'=>'mp3','audio/wav','audio/x-wav','audio/vnd.wave'=>'wav','audio/flac','audio/x-flac'=>'flac','audio/mp4','audio/x-m4a','video/mp4'=>'m4a','audio/aac','audio/x-aac'=>'aac',default=>'ogg'}).'"';
        $start=0;$end=$size-1;$status=200;$range=$r->header('Range');
        if($range!==null&&!$r->hasHeader('If-Range')){
            $bad=fn()=>response('',416,$headers+['Content-Range'=>'bytes */'.$size,'Content-Length'=>'0']);
            if(!preg_match('/^bytes=(\d{0,15})-(\d{0,15})$/D',$range,$m)||($m[1]===''&&$m[2]===''))return $bad();
            if($m[1]===''){if((int)$m[2]<1)return $bad();$start=max(0,$size-(int)$m[2]);}
            else{$start=(int)$m[1];if($m[2]!=='')$end=min($end,(int)$m[2]);}
            if($start>=$size||$end<$start)return $bad();
            $status=206;$headers['Content-Range']="bytes $start-$end/$size";
        }
        $length=$end-$start+1;$headers['Content-Length']=(string)$length;
        if($r->isMethod('HEAD'))return response('',$status,$headers);
        $stream=$storage->read($asset->artist_id,$asset->object_id);
        if($start>0){
            if(stream_get_meta_data($stream)['seekable']){if(fseek($stream,$start)!==0){fclose($stream);abort(503);}}
            else{ $remaining=$start;while($remaining>0&&!feof($stream)){$chunk=fread($stream,min(65536,$remaining));if($chunk===false||$chunk==='')break;$remaining-=strlen($chunk);}if($remaining){fclose($stream);abort(503);} }
        }
        return response()->stream(function()use($stream,$length){try{$left=$length;while($left>0&&!feof($stream)&&!connection_aborted()){$chunk=fread($stream,min(65536,$left));if($chunk===false||$chunk==='')break;echo $chunk;$left-=strlen($chunk);}}finally{fclose($stream);}},$status,$headers);
    }
}
