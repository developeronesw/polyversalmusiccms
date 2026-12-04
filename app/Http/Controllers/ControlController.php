<?php
namespace App\Http\Controllers;
use App\Models\Setting;
use App\Services\InstallationState;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Inertia\Inertia;
class ControlController
{
    public function dashboard() { return Inertia::render('Dashboard',['site'=>Setting::read('site',[]),'artistOnly'=>false]); }
    public function settings() { return Inertia::render('Settings',['site'=>Setting::read('site',[])]); }
    public function saveSettings(Request $request) {
        $v=$request->validate(['name'=>'required|string|max:120','timezone'=>'required|timezone','currency'=>'required|in:USD,CAD,GBP,EUR']);
        DB::transaction(function() use ($v,$request) {
            Setting::put('site',array_replace(Setting::read('site',[]),$v));
            DB::table('audit_events')->insert(['user_id'=>$request->user()->id,'event'=>'settings.updated','created_at'=>now()]);
        });
        return back()->with('status','Settings saved.');
    }
    public function logo() {
        $file=Setting::read('site',[])['logo']??null;
        abort_unless(is_string($file)&&in_array($file,['logo.jpg','logo.jpeg','logo.png','logo.webp'],true)&&is_file(InstallationState::path($file)),404);
        return response()->file(InstallationState::path($file),['X-Content-Type-Options'=>'nosniff','Cache-Control'=>'public, max-age=300']);
    }
    public function updates() { return Inertia::render('Updates',['version'=>config('polyversal.version'),'result'=>session('update_result')]); }
    public function checkUpdates() {
        $result=['status'=>'unavailable','message'=>'No verified release information is available.'];
        try {
            $response=Http::acceptJson()->withUserAgent('PolyversalMusicCMS/'.config('polyversal.version'))->connectTimeout(4)->timeout(8)->get(config('polyversal.release_api'));
            if ($response->successful() && !$response->json('draft') && !$response->json('prerelease') && preg_match('/^v?\d+\.\d+\.\d+$/',(string)$response->json('tag_name'))) {
                $tag=ltrim($response->json('tag_name'),'v');
                $result=['status'=>version_compare($tag,config('polyversal.version'),'>')?'available':'current','version'=>$tag,'message'=>'Release metadata only. Signature verification and installation are not implemented.'];
            }
        } catch (\Throwable $e) {}
        return back()->with('update_result',$result);
    }
}
