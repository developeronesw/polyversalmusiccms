<?php
namespace App\Services;
final class YouTubeId
{
    public static function parse(string $input): ?string
    {
        $input=trim($input);
        if(preg_match('/^[A-Za-z0-9_-]{11}$/D',$input))return $input;
        $url=parse_url($input);
        if(!is_array($url)||($url['scheme']??'')!=='https'||isset($url['user'])||isset($url['pass'])||isset($url['port']))return null;
        $host=strtolower($url['host']??'');$path=$url['path']??'';$id=null;
        if($host==='youtu.be')$id=substr($path,1);
        elseif(in_array($host,['youtube.com','www.youtube.com','m.youtube.com','www.youtube-nocookie.com'],true)){
            if($path==='/watch'){
                parse_str($url['query']??'',$query);$id=$query['v']??null;
            }elseif(preg_match('#^/(?:shorts|embed|live)/([A-Za-z0-9_-]{11})/?$#D',$path,$m))$id=$m[1];
        }
        return is_string($id)&&preg_match('/^[A-Za-z0-9_-]{11}$/D',$id)?$id:null;
    }
}
