<?php
namespace App\Http\Controllers;
use App\Services\MediaStorage;
use App\Services\PublicMusic;
use Illuminate\Http\Request;

final class PublicPreviewController
{
    public function show(Request $request,int $id,MediaStorage $storage)
    {
        // Do not trust a caller-provided asset ID. Only the validated preview relation is selectable.
        $asset=PublicMusic::tracks()->where('t.id',$id)->select('m.artist_id','m.object_id','m.bytes')->first();
        abort_unless($asset,404);
        $stream=$storage->read($asset->artist_id,$asset->object_id);
        try{$data=stream_get_contents($stream,1000001);}finally{fclose($stream);}
        abort_unless(is_string($data)&&strlen($data)===(int)$asset->bytes,404);
        $size=strlen($data);
        $headers=['Content-Type'=>'audio/mpeg','X-Content-Type-Options'=>'nosniff','Cache-Control'=>'private, no-store','Accept-Ranges'=>'bytes'];
        $range=$request->header('Range');
        // No ETag or Last-Modified validators; an If-Range request receives the entire preview.
        if($range===null||$request->hasHeader('If-Range'))return response($data,200,$headers+['Content-Length'=>(string)$size]);
        $invalid=fn()=>response('',416,$headers+['Content-Range'=>'bytes */'.$size,'Content-Length'=>'0']);
        if(!preg_match('/^bytes=(\d{0,15})-(\d{0,15})$/D',$range,$m)||($m[1]===''&&$m[2]===''))return $invalid();
        if($m[1]===''){
            $suffix=(int)$m[2];if($suffix<1)return $invalid();
            $start=max(0,$size-$suffix);$end=$size-1;
        }else{
            $start=(int)$m[1];$end=$m[2]===''?$size-1:min($size-1,(int)$m[2]);
        }
        if($start>=$size||$end<$start)return $invalid();
        $length=$end-$start+1;
        return response(substr($data,$start,$length),206,$headers+['Content-Length'=>(string)$length,'Content-Range'=>"bytes $start-$end/$size"]);
    }
}
