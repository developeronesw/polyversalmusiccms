<?php
namespace Tests\Feature;
use App\Services\AlbumArchive;
use InvalidArgumentException;
use Tests\TestCase;
use ZipArchive;
class AlbumArchiveTest extends TestCase
{
    private function fixture(array $files,?string $link=null): string
    {
        $path=tempnam(sys_get_temp_dir(),'pv-album-');
        $zip=new ZipArchive();
        if($zip->open($path,ZipArchive::OVERWRITE)!==true)throw new \RuntimeException('Cannot create fixture.');
        foreach($files as $name=>$bytes)$zip->addFromString($name,$bytes);
        if($link!==null)$zip->setExternalAttributesName($link,ZipArchive::OPSYS_UNIX,0120777<<16);
        $zip->close();return $path;
    }
    private function wav(): string
    {
        $pcm=str_repeat("\0",16000);
        return 'RIFF'.pack('V',36+strlen($pcm)).'WAVEfmt '.pack('VvvVVvv',16,1,1,8000,16000,2,16).'data'.pack('V',strlen($pcm)).$pcm;
    }
    public function test_archive_streams_tracks_in_natural_order(): void
    {
        $wav=$this->wav();
        $path=$this->fixture(['Album/10 Last.wav'=>$wav,'Album/2 Second.wav'=>$wav,'Album/1 First.wav'=>$wav,'Album/cover.jpg'=>'ignored']);
        try{
            $names=[];
            $count=(new AlbumArchive())->read($path,function($stream,$name,$mime,$size,$title)use(&$names,$wav){
                $names[]=$title;
                $this->assertSame(strlen($wav),$size);
                $this->assertSame($wav,stream_get_contents($stream));
            });
            $this->assertSame(3,$count);
            $this->assertSame(['First','Second','Last'],$names);
        }finally{unlink($path);}
    }
    public function test_unsafe_archives_are_rejected_before_consuming_audio(): void
    {
        $wav=$this->wav();
        $cases=[
            [['../bad.wav'=>$wav],null],
            [['/absolute.wav'=>$wav],null],
            [['folder\\bad.wav'=>$wav],null],
            [['good.wav'=>$wav,'GOOD.wav'=>$wav],null],
            [['bad.wav'=>'not an audio recording'],null],
            [['cover.jpg'=>'ignored'],null],
            [['good.wav'=>$wav,'script.php'=>'ignored'],null],
            [['link.wav'=>$wav],'link.wav'],
        ];
        foreach($cases as [$files,$link]){
            $path=$this->fixture($files,$link);
            try{
                (new AlbumArchive())->read($path,fn()=> $this->fail('Unsafe archive was consumed.'));
                $this->fail('Unsafe archive was accepted.');
            }catch(InvalidArgumentException $e){$this->assertNotEmpty($e->getMessage());}
            finally{unlink($path);}
        }
    }
}
