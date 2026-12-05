<?php
namespace App\Services;
final class LabelRules
{
    public static function royalty(int $cents,int $bps):int
    {
        if($cents<0||$cents>1000000000||$bps<0||$bps>10000)throw new \InvalidArgumentException('Invalid royalty inputs.');
        return intdiv($cents*$bps,10000);
    }
    public static function progress(int $previous,int $reported,int $wall,int $duration):int
    {
        if($previous<0||$reported<$previous||$wall<0||$duration<1)return $previous;
        return min($duration,$reported,$previous+min(15000,$wall));
    }
}
