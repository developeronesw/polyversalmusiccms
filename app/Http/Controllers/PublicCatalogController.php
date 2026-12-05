<?php
namespace App\Http\Controllers;
use App\Models\Setting;
use App\Services\PublicMusic;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
class PublicCatalogController
{
    private function roster() {
        return DB::table('artists')->where('active',true)->where('published',true)->select('id','name','slug','genre','bio','artwork_id','kind');
    }
    public function home() {
        return Inertia::render('Home',['site'=>Setting::read('site',[]),...\App\Services\WebsiteContent::homepage()]);
    }
    public function artists() {
        return Inertia::render('Roster',['site'=>Setting::read('site',[]),'artists'=>$this->roster()->orderBy('name')->paginate(24)]);
    }
    public function show(string $slug) {
        $artist=$this->roster()->where('slug',$slug)->first();
        abort_unless($artist,404);
        return Inertia::render('ArtistProfile',['site'=>Setting::read('site',[]),'artist'=>$artist,'releases'=>PublicMusic::cards()->where('r.artist_id',$artist->id)->orderByDesc('r.updated_at')->limit(24)->get()]);
    }
    public function music()
    {
        return Inertia::render('Music',['site'=>Setting::read('site',[]),'releases'=>PublicMusic::cards()->orderByDesc('r.updated_at')->paginate(24)]);
    }
    public function release(string $artist,string $slug)
    {
        $release=PublicMusic::cards()->where('a.slug',$artist)->where('r.slug',$slug)->addSelect('r.description')->first();
        abort_unless($release,404);
        $tracks=PublicMusic::tracks()->where('r.id',$release->id)->orderBy('t.position')->get(['t.id','t.title','t.position','t.duration_ms','t.preview_duration_ms','t.waveform']);
        foreach($tracks as $track)$track->waveform=$track->waveform===null?[]:json_decode($track->waveform,true,8,JSON_THROW_ON_ERROR);
        return Inertia::render('Release',['site'=>Setting::read('site',[]),'release'=>$release,'tracks'=>$tracks]);
    }
}
