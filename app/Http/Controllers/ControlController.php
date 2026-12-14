<?php
namespace App\Http\Controllers;
use App\Models\Setting;
use App\Services\InstallationState;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Mail;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
class ControlController
{
    public function dashboard(Request $r) {
        $days=in_array((int)$r->query('days',30),[7,30,90],true)?(int)$r->query('days',30):30;
        return Inertia::render('Dashboard',['site'=>Setting::read('site',[]),'artistOnly'=>false,...\App\Services\WorkspaceOverview::read($r->user(),false,$days)]);
    }
    public function audit(Request $r) {
        abort_unless($r->user()->role==='owner',403);
        $events=DB::table('audit_events as e')->leftJoin('users as u','u.id','=','e.user_id')->orderByDesc('e.id')->paginate(50,['e.id','e.event','e.created_at','u.username']);
        return Inertia::render('AuditLog',['events'=>$events,'version'=>config('polyversal.version')])->toResponse($r)->header('Cache-Control','private, no-store');
    }
    public function settings() {
        $stored=Setting::read('smtp',[]);
        // Never send stored credentials to the frontend.
        $smtp=['configured'=>isset($stored['encrypted'])];
        return Inertia::render('Settings',['site'=>Setting::read('site',[]),'smtp'=>$smtp]);
    }
    public function saveSettings(Request $request) {
        $v=$request->validate([
            'name'=>'required|string|max:120','timezone'=>'required|timezone','currency'=>'required|in:USD,CAD,GBP,EUR',
            'logo'=>'nullable|image|mimes:jpg,jpeg,png,webp|max:2048|dimensions:max_width=4096,max_height=4096',
            'login_art'=>'nullable|image|mimes:jpg,jpeg,png,webp|max:4096|dimensions:max_width=4096,max_height=4096',
            'smtp_host'=>'nullable|string|max:255','smtp_port'=>'nullable|integer|in:465,587','smtp_user'=>'nullable|string|max:255','smtp_password'=>'nullable|string|max:500','smtp_from'=>'nullable|email|max:254',
        ]);
        // Credential changes belong exclusively to the owner-only integration routes.
        if($request->filled('smtp_host')||$request->filled('smtp_password')||$request->filled('smtp_user')||$request->filled('smtp_from'))abort(403);
        $logo=null;
        if ($request->hasFile('logo')) {
            $file=$request->file('logo');
            $logo='logo-'.bin2hex(random_bytes(16)).'.'.$file->guessExtension();
            $file->move(config('polyversal.data_path'),$logo);
            chmod(InstallationState::path($logo),0600);
        }
        $loginArt=null;
        if ($request->hasFile('login_art')) {
            $file=$request->file('login_art'); $loginArt='login-art-'.bin2hex(random_bytes(16)).'.'.$file->guessExtension();
            $file->move(config('polyversal.data_path'),$loginArt); chmod(InstallationState::path($loginArt),0600);
        }
        DB::transaction(function() use ($v,$request,$logo,$loginArt) {
            $site=array_replace(Setting::read('site',[]),array_intersect_key($v,array_flip(['name','timezone','currency'])));
            if ($logo!==null) $site['logo']=$logo;
            if ($loginArt!==null) $site['login_art']=$loginArt;
            Setting::put('site',$site);
            DB::table('audit_events')->insert(['user_id'=>$request->user()->id,'event'=>'settings.updated','created_at'=>now()]);
        });
        return back()->with('status','Settings saved.');
    }
    public function logo() {
        $file=Setting::read('site',[])['logo']??null;
        abort_unless(is_string($file)&&preg_match('/^logo(?:-[a-f0-9]{32})?\.(?:jpg|jpeg|png|webp)$/D',$file)&&is_file(InstallationState::path($file)),404);
        return response()->file(InstallationState::path($file),['X-Content-Type-Options'=>'nosniff','Cache-Control'=>'no-cache']);
    }
    public function loginArt() {
        $file=Setting::read('site',[])['login_art']??null;
        abort_unless(is_string($file)&&preg_match('/^login-art-[a-f0-9]{32}\\.(?:jpg|jpeg|png|webp)$/D',$file)&&is_file(InstallationState::path($file)),404);
        return response()->file(InstallationState::path($file),['X-Content-Type-Options'=>'nosniff','Cache-Control'=>'no-cache']);
    }
    public function updates() { return Inertia::render('Updates',['installedCommit'=>\App\Services\CommitUpdates::installed(),'version'=>config('polyversal.version'),'result'=>session('update_result'),'stageResult'=>session('stage_result'),'verificationReady'=>is_file(InstallationState::path('update-public.pem')),'managedEnabled'=>config('polyversal.managed_updates'),'candidates'=>\App\Services\UpgradeRequests::candidates(),'activation'=>Setting::read('upgrade_request',[])]); }
    public function checkUpdates() {
        $result=['status'=>'unavailable','message'=>'No verified release information is available.'];
        try {
            $response=Http::acceptJson()->withUserAgent('PolyversalMusicCMS/'.config('polyversal.version'))->connectTimeout(4)->timeout(8)->get(config('polyversal.release_api'));
            if ($response->status()===404) {
                $result['message']='No published stable GitHub release was found. A branch commit or QA artifact cannot be installed here.';
            }
            if ($response->successful() && !$response->json('draft') && !$response->json('prerelease') && preg_match('/^v?\d+\.\d+\.\d+$/',(string)$response->json('tag_name'))) {
                $tag=ltrim($response->json('tag_name'),'v');
                $newer=version_compare($tag,config('polyversal.version'),'>');
                $required=['PolyversalMusicCMS-'.$tag.'.zip','release-manifest.json','release-manifest.sig'];
                $assets=collect($response->json('assets',[]))->where('state','uploaded')->where('size','>',0)->pluck('name')->all();
                $missing=array_diff($required,$assets);
                $result=['status'=>$newer?'available':'current','version'=>$tag,'tag'=>$response->json('tag_name'),
                    'message'=>$newer?'All three release assets are present. Verify the signature and package before activation.':'This installation is up to date.'];
                if ($newer && $missing) {
                    $result['status']='incomplete';
                    $result['message']='Release missing '.implode(', ',$missing).'. Download disabled.';
                }
            }
        } catch (\Throwable $e) {}
        if (request()->boolean('include_commits')) {
            try {
                $result['history']=\App\Services\CommitUpdates::compare($result['status']==='available' ? $result['tag'] : null);
            } catch (\Throwable $e) {
                $result['history']=['state'=>'unavailable'];
            }
        }
        return back()->with('update_result',$result);
    }
    public function stageUpdate(Request $request, \App\Services\ReleaseStager $stager) {
        $v=$request->validate(['tag'=>'required|string|max:32','commit'=>['nullable','string','regex:/^[a-f0-9]{40}$/D']]);
        try {
            $commit=$v['commit']??null;
            if ($commit && (\App\Services\CommitUpdates::compare($v['tag'])['eligible']??null)!==$commit) {
                throw new \RuntimeException('The commit is no longer eligible.');
            }
            $result=$stager->stage($v['tag'],$commit);
            DB::table('audit_events')->insert(['user_id'=>$request->user()->id,'event'=>'update.staged','details'=>json_encode(['version'=>$result['version'],'sha256'=>$result['sha256']]),'created_at'=>now()]);
            return back()->with('stage_result',['status'=>'staged','version'=>$result['version'],'message'=>'Verified package saved privately. Select it for activation when the deployment service is provisioned.']);
        } catch (\Throwable $e) { return back()->with('stage_result',['status'=>'failed','message'=>'Release could not be verified or staged. No application files changed. Check signing configuration, release assets and server logs.']); }
    }
    public function requestActivation(Request $request) {
        $v=$request->validate(['version'=>'required|string|max:32','sha256'=>'required|regex:/^[a-f0-9]{64}$/D','password'=>'required|string|max:128']);
        if (!\Illuminate\Support\Facades\Hash::check($v['password'],$request->user()->password)) throw ValidationException::withMessages(['password'=>'Incorrect account password.']);
        try {
            \App\Services\UpgradeRequests::request($request->user(),$v['version'],$v['sha256']);
        } catch (\Throwable $e) { throw ValidationException::withMessages(['version'=>'Activation request rejected. Confirm the staged signature, deployment configuration and pending request status.']); }
        return back()->with('status','Activation authorized. The configured deployment service must claim the request.');
    }
}
