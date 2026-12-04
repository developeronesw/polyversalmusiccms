<?php
namespace App\Http\Controllers;
use App\Models\Setting;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
class PublicCatalogController
{
    private function roster() {
        return DB::table('artists')->where('active',true)->where('published',true)->select('id','name','slug','genre','bio','artwork_id','kind');
    }
    public function home() {
        return Inertia::render('Home',['site'=>Setting::read('site',[]),'artists'=>$this->roster()->orderBy('name')->limit(12)->get()]);
    }
    public function artists() {
        return Inertia::render('Roster',['site'=>Setting::read('site',[]),'artists'=>$this->roster()->orderBy('name')->paginate(24)]);
    }
    public function show(string $slug) {
        $artist=$this->roster()->where('slug',$slug)->first();
        abort_unless($artist,404);
        return Inertia::render('ArtistProfile',['site'=>Setting::read('site',[]),'artist'=>$artist]);
    }
}
