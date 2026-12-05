<?php
namespace Tests\Feature;
use App\Services\LabelRules;
use Tests\TestCase;
class LabelRulesTest extends TestCase{
    public function test_integer_royalty_rounding_and_bounds():void{
        foreach([[5,7000,3],[50,7000,35],[99,8000,79],[100,10000,100],[100,0,0]] as [$c,$b,$v])$this->assertSame($v,LabelRules::royalty($c,$b));
        $this->expectException(\InvalidArgumentException::class);LabelRules::royalty(1,10001);
    }
    public function test_playback_never_advances_beyond_bounded_wall_time():void{
        foreach([[0,30000,10000,60000,10000],[10000,90000,100000,60000,25000],[20000,10000,10000,60000,20000],[59000,70000,10000,60000,60000]] as [$p,$r,$w,$d,$v])$this->assertSame($v,LabelRules::progress($p,$r,$w,$d));
    }
}
