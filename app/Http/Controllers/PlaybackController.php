<?php
namespace App\Http\Controllers;
use App\Services\{PublicMusic,Commerce,LabelRules,CatalogAccess,LabelSecurity as Guard};
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Carbon;
use Inertia\Inertia;
final class PlaybackController
{
    private function viewer(Request $r):string {
        return hash_hmac('sha256',$r->user()?'user:'.$r->user()->id:'session:'.$r->session()->getId(),(string)config('app.key'));
    }
    private function playable(Request $r,int $track,string $mode):?object{
        $t=PublicMusic::tracks()->where('t.id',$track)->first(['t.id','r.artist_id','t.preview_duration_ms','t.duration_ms','t.stream_id']);
        if(!$t)return null;
        if($mode==='full'){
            $u=$r->user();if(!$u||!$t->stream_id)return null;
            if($u->hasAnyRole(\App\Models\User::PRIVILEGED_ROLES)&&(!$u->mfa_secret||$r->session()->get('mfa_verified')!==[$u->id,$u->mfa_version]))return null;
            $record=Commerce::track($track);if(!$record||!Commerce::allows($u,$record))return null;
        }
        return $t;
    }
    public function start(Request $r){
        if(!config('polyversal.label_alpha'))return response()->json(['token'=>null]);
        $v=$r->validate(['track_id'=>'required|integer|min:1','mode'=>'required|in:preview,full']);
        $t=$this->playable($r,(int)$v['track_id'],$v['mode']);abort_unless($t,404);
        $duration=(int)($v['mode']==='full'?$t->duration_ms:$t->preview_duration_ms);abort_unless($duration>0&&$duration<=3600000,422);
        $token=bin2hex(random_bytes(32));$viewer=$this->viewer($r);
        DB::table('play_sessions')->insert(['token_hash'=>hash('sha256',$token),'viewer_hash'=>$viewer,'track_id'=>$t->id,'artist_id'=>$t->artist_id,'mode'=>$v['mode'],'duration_ms'=>$duration,'last_seen'=>now(),'expires_at'=>now()->addHours(2),'created_at'=>now(),'updated_at'=>now()]);
        return response()->json(['token'=>$token])->header('Cache-Control','private, no-store');
    }
    public function progress(Request $r){
        abort_unless(config('polyversal.label_alpha'),403);
        $v=$r->validate(['play_token'=>'required|string|regex:/^[a-f0-9]{64}$/D','sequence'=>'required|integer|min:1|max:10000','listened_ms'=>'required|integer|min:0|max:3600000']);
        DB::transaction(function()use($r,$v){
            $s=DB::table('play_sessions')->where('token_hash',hash('sha256',$v['play_token']))->where('viewer_hash',$this->viewer($r))->where('expires_at','>',now())->lockForUpdate()->first();
            abort_unless($s,404);
            if((int)$v['sequence']<=$s->sequence)return;
            abort_unless($this->playable($r,$s->track_id,$s->mode),404);
            $wall=(int)max(0,Carbon::parse($s->last_seen)->diffInMilliseconds(now(),false));
            $ms=LabelRules::progress((int)$s->listened_ms,(int)$v['listened_ms'],$wall,(int)$s->duration_ms);
            $updates=['listened_ms'=>$ms,'sequence'=>$v['sequence'],'last_seen'=>now(),'updated_at'=>now()];
            if(!$s->qualified_at&&$ms>=30000)$updates['qualified_at']=now();
            if(!$s->completed_at&&$ms*100>=$s->duration_ms*95)$updates['completed_at']=now();
            DB::table('play_sessions')->where('id',$s->id)->update($updates);
        });return response()->json(['accepted'=>true])->header('Cache-Control','private, no-store');
    }
    public function report(Request $r){
        Guard::mfa($r);$owner=$r->is('admin/*');if($owner)Guard::owner($r);
        $days=in_array((int)$r->query('days',30),[7,30,90],true)?(int)$r->query('days',30):30;
        $q=DB::table('play_sessions as s')->whereIn('s.artist_id',CatalogAccess::artists($r->user(),$owner)->select('id'))->where('s.created_at','>=',now()->subDays($days));
        $modes=(clone $q)->selectRaw("s.mode, count(*) as started, count(s.qualified_at) as qualified, count(s.completed_at) as completed, count(distinct case when s.qualified_at is not null then s.viewer_hash end) as unique_listeners")->groupBy('s.mode')->get();
        $tracks=(clone $q)->join('tracks as t','t.id','=','s.track_id')->join('artists as a','a.id','=','s.artist_id')->selectRaw('t.id,t.title,a.name as artist,s.mode,count(s.qualified_at) as qualified,count(s.completed_at) as completed')->groupBy('t.id','t.title','a.name','s.mode')->orderByDesc('qualified')->limit(50)->get();
        $daily=(clone $q)->selectRaw("date(s.created_at) as day,s.mode,count(s.qualified_at) as qualified")->groupByRaw('date(s.created_at),s.mode')->orderBy('day')->get();
        return Guard::privatePage(Inertia::render('Analytics',['owner'=>$owner,'days'=>$days,'modes'=>$modes,'tracks'=>$tracks,'daily'=>$daily]),$r);
    }
}
