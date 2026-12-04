<?php
namespace App\Services;

use InvalidArgumentException;
use RuntimeException;
use ZipArchive;

/** Bounded read-only ZIP reader. Archive paths are never used as filesystem paths. */
final class AlbumArchive
{
    private const TRACK_LIMIT=20;
    private const FILE_LIMIT=52428800;
    private const TOTAL_LIMIT=209715200;
    private const ARCHIVE_LIMIT=83886080;
    private const AUDIO=['mp3','wav','flac','m4a','aac','ogg'];
    private const MIMES=['audio/mpeg','audio/mp3','audio/wav','audio/x-wav','audio/vnd.wave','audio/flac','audio/x-flac','audio/mp4','audio/x-m4a','audio/aac','audio/x-aac','audio/ogg','application/ogg','video/mp4'];

    /** Calls the consumer with a temporary readable stream, basename, MIME, size and fallback title. */
    public function read(string $path,callable $consumer): int
    {
        $size=filesize($path);
        if ($size===false||$size<1||$size>self::ARCHIVE_LIMIT) throw new InvalidArgumentException('Invalid ZIP size.');
        $zip=new ZipArchive();
        if ($zip->open($path,ZipArchive::CHECKCONS)!==true) throw new InvalidArgumentException('Invalid ZIP archive.');
        try {
            $tracks=$this->inspect($zip);
            foreach ($tracks as $entry) {
                $src=$zip->getStreamIndex($entry['index']);
                if (!is_resource($src)) throw new InvalidArgumentException('Unreadable ZIP entry.');
                $tmp=tmpfile();
                if (!is_resource($tmp)) { fclose($src); throw new RuntimeException('Temporary storage unavailable.'); }
                try {
                    // Bound the actual decompressed stream, not only its central directory metadata.
                    $actual=stream_copy_to_stream($src,$tmp,$entry['size']+1);
                    if ($actual!==$entry['size']||!feof($src)) throw new InvalidArgumentException('ZIP entry size mismatch.');
                    rewind($tmp);
                    $meta=stream_get_meta_data($tmp);
                    $mime=(new \finfo(FILEINFO_MIME_TYPE))->file($meta['uri']);
                    if (!is_string($mime)||!in_array($mime,self::MIMES,true)) throw new InvalidArgumentException('Unsupported audio file in ZIP.');
                    rewind($tmp);
                    $consumer($tmp,$entry['name'],$mime,$actual,$entry['title']);
                } finally { fclose($src); if(is_resource($tmp))fclose($tmp); }
            }
            return count($tracks);
        } finally { $zip->close(); }
    }

    private function inspect(ZipArchive $zip): array
    {
        if($zip->numFiles<1||$zip->numFiles>200) throw new InvalidArgumentException('ZIP has too many entries or is empty.');
        $entries=[];$seen=[];$total=0;
        for($i=0;$i<$zip->numFiles;$i++){
            $s=$zip->statIndex($i);
            if(!is_array($s))throw new InvalidArgumentException('Unreadable ZIP metadata.');
            $name=$s['name'];
            if(!is_string($name)||strlen($name)>512||!mb_check_encoding($name,'UTF-8')||preg_match('/[\x00-\x1f\x7f\\\\:]/',$name)||str_starts_with($name,'/')||str_contains($name,'//')||preg_match('#(^|/)\.\.?(/|$)#',$name)) throw new InvalidArgumentException('Unsafe ZIP entry path.');
            $normalized=mb_strtolower(rtrim($name,'/'),'UTF-8');
            if(isset($seen[$normalized]))throw new InvalidArgumentException('Duplicate ZIP entry.');
            $seen[$normalized]=true;
            if($zip->getExternalAttributesIndex($i,$os,$attributes)&&$os===ZipArchive::OPSYS_UNIX){
                $type=($attributes>>16)&0170000;
                if(!in_array($type,[0,0040000,0100000],true))throw new InvalidArgumentException('Special ZIP entries are not allowed.');
                if(($type===0040000&&!str_ends_with($name,'/'))||($type===0100000&&str_ends_with($name,'/')))throw new InvalidArgumentException('Inconsistent ZIP entry type.');
            }
            if(($s['encryption_method']??0)!==0)throw new InvalidArgumentException('Encrypted ZIP entries are not supported.');
            if(!is_int($s['size'])||$s['size']<0||$s['size']>self::FILE_LIMIT)throw new InvalidArgumentException('ZIP entry exceeds limit.');
            $total+=$s['size'];
            if($total>self::TOTAL_LIMIT)throw new InvalidArgumentException('Expanded ZIP exceeds limit.');
            if(str_ends_with($name,'/')){if($s['size']!==0)throw new InvalidArgumentException('Invalid directory entry.');continue;}
            $base=basename($name);$ext=strtolower(pathinfo($base,PATHINFO_EXTENSION));
            // Common album cover files and macOS metadata are ignored, not extracted.
            if(str_starts_with($name,'__MACOSX/')||$base==='.DS_Store'||in_array($ext,['jpg','jpeg','png','webp','txt'],true))continue;
            if(!in_array($ext,self::AUDIO,true)||$s['size']<1)throw new InvalidArgumentException('ZIP contains an unsupported file.');
            $title=trim(pathinfo($base,PATHINFO_FILENAME));
            $title=preg_replace('/^\d{1,3}[\s._-]+/u','',$title)?:$title;
            if($title==='')$title='Untitled track';
            $entries[]=['index'=>$i,'path'=>$name,'name'=>mb_substr($base,0,250),'title'=>mb_substr($title,0,180),'size'=>$s['size']];
            if(count($entries)>self::TRACK_LIMIT)throw new InvalidArgumentException('ZIP exceeds 20 tracks.');
        }
        if(!$entries)throw new InvalidArgumentException('No supported audio tracks found.');
        usort($entries,fn($a,$b)=>strnatcasecmp($a['path'],$b['path'])?:strcmp($a['path'],$b['path']));
        return $entries;
    }
}
