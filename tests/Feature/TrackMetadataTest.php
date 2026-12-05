<?php
namespace Tests\Feature;
use App\Services\TrackMetadata;
use Tests\TestCase;
class TrackMetadataTest extends TestCase{
    public function test_complete_tags_reorder_and_agree_on_album():void{
        $plan=TrackMetadata::plan([(object)['id'=>1,'title'=>'Fallback','position'=>1,'metadata'=>'{"title":"Second","track":"2/2","album":"Test"}'],(object)['id'=>2,'title'=>'Fallback','position'=>2,'metadata'=>'{"title":"First","track":"1/2","album":"Test"}']]);
        $this->assertTrue($plan['reorder']);$this->assertSame('Test',$plan['album']);$this->assertSame([2,1],array_column($plan['tracks'],'position'));
    }
    public function test_conflicting_tags_keep_existing_order():void{
        $plan=TrackMetadata::plan([(object)['id'=>1,'title'=>'Original','position'=>1,'metadata'=>'{"track":"1","album":"A"}'],(object)['id'=>2,'title'=>'Other','position'=>2,'metadata'=>'{"track":"1","album":"B"}']]);
        $this->assertFalse($plan['reorder']);$this->assertNull($plan['album']);$this->assertSame(['Original','Other'],array_column($plan['tracks'],'title'));
    }
}
