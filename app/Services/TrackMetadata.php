<?php
namespace App\Services;
final class TrackMetadata
{
    /** Metadata never changes artist identity. Reorder only if all numbers form a complete sequence. */
    public static function plan(iterable $tracks): array
    {
        $entries=[];$numbers=[];$albums=[];
        foreach($tracks as $t){
            $tags=json_decode($t->metadata??'{}',true,16,JSON_THROW_ON_ERROR);
            $title=trim((string)($tags['title']??''));
            $album=trim((string)($tags['album']??''));
            $albums[]=$album;
            $number=preg_match('/^([1-9][0-9]{0,2})(?:\/[1-9][0-9]{0,2})?$/D',trim((string)($tags['track']??'')),$m)?(int)$m[1]:0;
            $numbers[]=$number;
            $entries[]=['id'=>$t->id,'title'=>$title!==''?mb_substr($title,0,180):$t->title,'position'=>$t->position,'tag_position'=>$number];
        }
        $sorted=$numbers;sort($sorted);
        $reorder=count($entries)>0&&$sorted===range(1,count($entries));
        if($reorder)foreach($entries as &$entry)$entry['position']=$entry['tag_position'];
        unset($entry);
        $album=count(array_unique($albums))===1&&($albums[0]??'')!==''?mb_substr($albums[0],0,180):null;
        return ['tracks'=>$entries,'album'=>$album,'reorder'=>$reorder];
    }
}
