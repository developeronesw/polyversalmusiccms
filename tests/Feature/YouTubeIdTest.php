<?php
namespace Tests\Feature;
use App\Services\YouTubeId;
use Tests\TestCase;
class YouTubeIdTest extends TestCase {
    public function test_supported_ids_and_urls():void {
        $id='AbCdEf123_-';
        foreach([$id,'https://youtu.be/'.$id.'?si=abc','https://www.youtube.com/watch?v='.$id,'https://youtube.com/shorts/'.$id,'https://www.youtube-nocookie.com/embed/'.$id] as $url)$this->assertSame($id,YouTubeId::parse($url));
        foreach(['javascript:alert(1)','https://youtube.com.evil.test/watch?v='.$id,'https://youtube.com@evil.test/watch?v='.$id,'http://youtu.be/'.$id,'https://youtube.com/watch?v[]=abc','https://youtu.be/'.$id.'/more','<iframe src="https://youtu.be/'.$id.'">'] as $url)$this->assertNull(YouTubeId::parse($url));
    }
}
