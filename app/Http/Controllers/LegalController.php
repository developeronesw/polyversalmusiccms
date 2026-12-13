<?php
namespace App\Http\Controllers;
use App\Models\User;
use App\Services\{LabelSecurity as Guard,LegalVault};
use Illuminate\Http\Request;
use Illuminate\Support\Facades\{DB,Crypt};
use Illuminate\Support\Carbon;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
final class LegalController
{
    private function caseFor(Request $r,int $id):object{
        Guard::mfa($r);
        $q=DB::table('artist_cases')->where('id',$id);
        if($r->is('admin/*'))Guard::owner($r);else $q->where('user_id',$r->user()->id)->whereIn('status',['claimed','approved']);
        $c=$q->first();abort_unless($c,404);return $c;
    }
    public function index(Request $r){
        Guard::owner($r);
        $cases=DB::table('artist_cases as c')->join('artists as a','a.id','=','c.artist_id')->orderByDesc('c.id')->paginate(30,['c.id','c.artist_id','c.user_id','c.kind','c.status','c.expires_at','a.name']);
        return Guard::privatePage(Inertia::render('LegalStudio',['cases'=>$cases,'artists'=>DB::table('artists')->whereNotIn('id',DB::table('artist_cases')->select('artist_id'))->orderBy('name')->limit(100)->get(['id','name','kind','user_id','published']),'candidates'=>User::where('role','listener')->whereNotNull('email_verified_at')->orderBy('id')->limit(100)->get(['id','username'])]),$r);
    }
    public function invite(Request $r){
        Guard::owner($r);Guard::password($r);
        $v=$r->validate(['artist_id'=>'required|integer|min:1','user_id'=>'required|integer|min:1']);
        $token=bin2hex(random_bytes(32));
        $id=DB::transaction(function()use($r,$v,$token){
            $a=DB::table('artists')->where('id',$v['artist_id'])->lockForUpdate()->first();abort_unless($a,404);
            $u=User::query()->lockForUpdate()->findOrFail($v['user_id']);
            if($a->kind!=='human'||$a->user_id!==null||$a->published||$u->roleNames()!==['listener']||!$u->hasVerifiedEmail()||DB::table('artist_cases')->where('artist_id',$a->id)->exists())throw ValidationException::withMessages(['artist_id'=>'Choose an unpublished, unassigned human artist and an existing verified listener.']);
            $id=DB::table('artist_cases')->insertGetId(['artist_id'=>$a->id,'user_id'=>$u->id,'kind'=>'human','status'=>'invited','invite_hash'=>hash('sha256',$token),'expires_at'=>now()->addHours(72),'created_at'=>now(),'updated_at'=>now()]);
            Guard::audit($r,'legal.invited',$id);return $id;
        });
        return response()->json(['case_id'=>$id,'invite_code'=>$token],201)->header('Cache-Control','private, no-store')->header('Referrer-Policy','no-referrer');
    }
    public function ai(Request $r){
        Guard::owner($r);Guard::password($r);
        $v=$r->validate(['artist_id'=>'required|integer|min:1']);
        DB::transaction(function()use($r,$v){
            $a=DB::table('artists')->where('id',$v['artist_id'])->lockForUpdate()->first();
            abort_unless($a&&$a->kind==='ai'&&($a->user_id===null||(int)$a->user_id===$r->user()->id),422);
            abort_if(DB::table('artist_cases')->where('artist_id',$a->id)->exists(),409);
            $id=DB::table('artist_cases')->insertGetId(['artist_id'=>$a->id,'user_id'=>$r->user()->id,'kind'=>'ai','status'=>'claimed','claimed_at'=>now(),'created_at'=>now(),'updated_at'=>now()]);
            Guard::audit($r,'legal.ai_case_created',$id);
        });return back()->with('status','AI ownership case created.');
    }
    public function revoke(Request $r,int $id){
        Guard::owner($r);Guard::password($r);
        DB::transaction(function()use($r,$id){
            abort_unless(DB::table('artist_cases')->where('id',$id)->where('status','invited')->update(['status'=>'revoked','invite_hash'=>null,'updated_at'=>now()]),409);
            Guard::audit($r,'legal.invite_revoked',$id);
        });return back()->with('status','Invitation revoked.');
    }
    public function renew(Request $r,int $id){
        Guard::owner($r);Guard::password($r);$token=bin2hex(random_bytes(32));
        DB::transaction(function()use($r,$id,$token){
            abort_unless(DB::table('artist_cases')->where('id',$id)->whereIn('status',['invited','revoked'])->update(['status'=>'invited','invite_hash'=>hash('sha256',$token),'expires_at'=>now()->addHours(72),'updated_at'=>now()]),409);
            Guard::audit($r,'legal.invite_renewed',$id);
        });return response()->json(['invite_code'=>$token])->header('Cache-Control','private, no-store')->header('Referrer-Policy','no-referrer');
    }
    public function claim(Request $r){
        abort_unless(config('polyversal.label_alpha'),503);
        abort_unless($r->user()->hasVerifiedEmail(),403);
        $v=$r->validate(['invite_code'=>'required|string|regex:/^[a-f0-9]{64}$/D']);
        DB::transaction(function()use($r,$v){
            $c=DB::table('artist_cases')->where('invite_hash',hash('sha256',$v['invite_code']))->where('user_id',$r->user()->id)->where('status','invited')->where('expires_at','>',now())->lockForUpdate()->first();
            if(!$c)throw ValidationException::withMessages(['invite_code'=>'Invalid or expired invitation.']);
            $u=User::query()->lockForUpdate()->findOrFail($r->user()->id);
            abort_unless($u->roleNames()===['listener']&&$u->hasVerifiedEmail(),403);
            DB::table('artist_cases')->where('id',$c->id)->update(['status'=>'claimed','invite_hash'=>null,'claimed_at'=>now(),'updated_at'=>now()]);
            Guard::audit($r,'legal.invite_claimed',$c->id);
        });return redirect('/security');
    }
    public function applicant(Request $r){
        abort_unless(config('polyversal.label_alpha'),503);
        $u=$r->user();$cases=[];
        if($u->hasVerifiedEmail()&&$u->mfa_secret&&$r->session()->get('mfa_verified')===[$u->id,$u->mfa_version])$cases=DB::table('artist_cases as c')->join('artists as a','a.id','=','c.artist_id')->where('c.user_id',$u->id)->whereIn('c.status',['claimed','approved'])->get(['c.id','c.kind','c.status','a.name']);
        return Guard::privatePage(Inertia::render('Onboarding',['cases'=>$cases,'verified'=>$u->hasVerifiedEmail(),'pending'=>DB::table('artist_cases')->where('user_id',$u->id)->where('status','claimed')->exists()]),$r);
    }
    public function show(Request $r,int $id){
        $c=$this->caseFor($r,$id);
        $docs=DB::table('legal_documents')->where('case_id',$id)->orderByDesc('id')->get(['id','kind','sha256','bytes','created_at']);
        $accepted=DB::table('contract_acceptances')->where('case_id',$id)->first(['document_id','document_hash','accepted_at']);
        return Guard::privatePage(Inertia::render('LegalCase',['record'=>['id'=>$c->id,'kind'=>$c->kind,'status'=>$c->status,'artist'=>DB::table('artists')->where('id',$c->artist_id)->value('name')],'documents'=>$docs,'acceptance'=>$accepted,'owner'=>$r->is('admin/*')]),$r);
    }
    public function upload(Request $r,int $id,LegalVault $vault){
        $c=$this->caseFor($r,$id);Guard::password($r);
        $v=$r->validate(['kind'=>'required|in:contract,id,w9,ownership','file'=>'required|file|max:10240|mimes:pdf,jpg,jpeg,png']);
        $file=$r->file('file');$mime=$file->getMimeType();
        $allowed=$r->is('admin/*')?($c->kind==='ai'?['ownership']:['contract']):['id','w9'];
        abort_unless(in_array($v['kind'],$allowed,true),403);
        abort_unless(in_array($mime,['application/pdf','image/jpeg','image/png'],true)&&($v['kind']==='id'||$mime==='application/pdf'),422);
        \App\Services\LegalScan::check($file->getRealPath());
        $bytes=file_get_contents($file->getRealPath(),false,null,0,10485761);
        abort_unless(is_string($bytes)&&strlen($bytes)>0&&strlen($bytes)<=10485760,422);
        if($mime==='application/pdf')abort_unless(str_starts_with($bytes,'%PDF-'),422);
        else {$image=@getimagesizefromstring($bytes);abort_unless($image&&$image[0]>0&&$image[1]>0&&$image[0]<=8192&&$image[1]<=8192&&$image['mime']===$mime,422);}
        $vid=null;
        try{DB::transaction(function()use($r,$id,$c,$v,$vault,$bytes,$mime,&$vid){
            $locked=DB::table('artist_cases')->where('id',$id)->lockForUpdate()->first();
            abort_unless($locked&&$locked->status==='claimed'&&$locked->user_id===$c->user_id,409);
            if(DB::table('legal_documents')->where('case_id',$id)->where('kind',$v['kind'])->exists())throw ValidationException::withMessages(['file'=>'A document of this type is already recorded. Request owner review; replacement is not automatic.']);
            $vid=$vault->store($c->artist_id,$bytes);
            $doc=DB::table('legal_documents')->insertGetId(['case_id'=>$id,'uploaded_by'=>$r->user()->id,'kind'=>$v['kind'],'vault_id'=>$vid,'sha256'=>hash('sha256',$bytes),'mime'=>$mime,'bytes'=>strlen($bytes),'created_at'=>now(),'updated_at'=>now()]);
            Guard::audit($r,'legal.document_uploaded',$doc);
        });}catch(\Throwable $e){
            if($vid)try{if(!DB::table('legal_documents')->where('vault_id',$vid)->exists())$vault->discardUncommitted($c->artist_id,$vid);}catch(\Throwable $cleanup){\Illuminate\Support\Facades\Log::warning('Uncommitted legal object requires reconciliation.');}
            throw $e;
        }
        // The authenticated private client can receive a definite result without
        // a referrer-dependent redirect. All authorization and scanning above remain mandatory.
        if($r->expectsJson())return response()->json(['stored'=>true,'message'=>'Document encrypted and stored privately.'],201)->header('Cache-Control','private, no-store')->header('Referrer-Policy','no-referrer');
        return redirect(($r->is('admin/*')?'/admin':'/onboarding').'/legal/'.$id)->with('status','Document encrypted and stored privately.');
    }
    public function download(Request $r,int $id,int $doc,LegalVault $vault){
        $c=$this->caseFor($r,$id);Guard::password($r);
        $d=DB::table('legal_documents')->where('case_id',$id)->where('id',$doc)->first();abort_unless($d,404);
        $bytes=$vault->read($c->artist_id,$d->vault_id);abort_unless(hash_equals($d->sha256,hash('sha256',$bytes)),409);
        Guard::audit($r,'legal.document_downloaded',$doc);
        $ext=match($d->mime){'application/pdf'=>'pdf','image/jpeg'=>'jpg','image/png'=>'png',default=>abort(404)};
        return response($bytes,200,['Content-Type'=>'application/octet-stream','Content-Disposition'=>'attachment; filename="legal-'.$doc.'.'.$ext.'"','Cache-Control'=>'private, no-store','X-Content-Type-Options'=>'nosniff','Content-Security-Policy'=>"default-src 'none'; sandbox",'Referrer-Policy'=>'no-referrer']);
    }
    public function accept(Request $r,int $id,LegalVault $vault){
        $c=$this->caseFor($r,$id);abort_unless(!$r->is('admin/*')&&$c->kind==='human',403);Guard::password($r);
        $v=$r->validate(['document_hash'=>'required|string|size:64','signer'=>'required|string|max:160','consent'=>'required|accepted']);
        DB::transaction(function()use($r,$id,$c,$v,$vault){
            $locked=DB::table('artist_cases')->where('id',$id)->lockForUpdate()->first();abort_unless($locked&&$locked->status==='claimed'&&$locked->user_id===$r->user()->id,409);
            $d=DB::table('legal_documents')->where('case_id',$id)->where('kind','contract')->first();abort_unless($d&&hash_equals($d->sha256,$v['document_hash']),409);
            abort_unless(hash_equals($d->sha256,hash('sha256',$vault->read($c->artist_id,$d->vault_id))),409);
            abort_if(DB::table('contract_acceptances')->where('case_id',$id)->exists(),409);
            $receipt=['signer'=>$v['signer'],'user_id'=>$r->user()->id,'document_hash'=>$d->sha256,'accepted_at'=>now()->toIso8601String(),'consent'=>'I reviewed this exact document and consent to electronic acceptance.'];
            DB::table('contract_acceptances')->insert(['case_id'=>$id,'document_id'=>$d->id,'user_id'=>$r->user()->id,'document_hash'=>$d->sha256,'encrypted_receipt'=>Crypt::encryptString(json_encode($receipt,JSON_THROW_ON_ERROR)),'accepted_at'=>now()]);
            Guard::audit($r,'legal.contract_accepted',$id);
        });return redirect('/onboarding/legal/'.$id)->with('status','Electronic acceptance recorded for the exact contract version.');
    }
    public function receipt(Request $r,int $id){
        $this->caseFor($r,$id);Guard::password($r);
        $record=DB::table('contract_acceptances')->where('case_id',$id)->first();abort_unless($record,404);
        Guard::audit($r,'legal.receipt_downloaded',$id);
        return response(Crypt::decryptString($record->encrypted_receipt),200,['Content-Type'=>'application/octet-stream','Content-Disposition'=>'attachment; filename="contract-receipt-'.$id.'.json"','Cache-Control'=>'private, no-store','X-Content-Type-Options'=>'nosniff']);
    }
    public function approve(Request $r,int $id,LegalVault $vault){
        Guard::owner($r);Guard::password($r);$r->validate(['reviewed'=>'required|accepted']);
        DB::transaction(function()use($r,$id,$vault){
            $c=DB::table('artist_cases')->where('id',$id)->lockForUpdate()->first();abort_unless($c&&$c->status==='claimed',409);
            $a=DB::table('artists')->where('id',$c->artist_id)->lockForUpdate()->first();abort_unless($a&&$a->kind===$c->kind&&($a->user_id===null||($c->kind==='ai'&&$a->user_id===$c->user_id)),409);
            $docs=DB::table('legal_documents')->where('case_id',$id)->get()->keyBy('kind');
            foreach($c->kind==='human'?['id','w9','contract']:['ownership'] as $kind){
                $d=$docs->get($kind);abort_unless($d&&hash_equals($d->sha256,hash('sha256',$vault->read($a->id,$d->vault_id))),409,'Required verified document missing.');
            }
            $u=User::query()->lockForUpdate()->findOrFail($c->user_id);
            if($c->kind==='human'){
                abort_unless($u->roleNames()===['listener']&&$u->hasVerifiedEmail()&&$u->mfa_secret,409);
                $sig=DB::table('contract_acceptances')->where('case_id',$id)->where('user_id',$u->id)->where('document_id',$docs['contract']->id)->where('document_hash',$docs['contract']->sha256)->exists();abort_unless($sig,409,'Contract acceptance missing.');
                $u->role='artist';$u->mfa_version=($u->mfa_version??0)+1;$u->setRememberToken(\Illuminate\Support\Str::random(60));$u->save();
            }else abort_unless($u->role==='owner',409);
            DB::table('artists')->where('id',$a->id)->update(['user_id'=>$u->id,'active'=>true,'updated_at'=>now()]);
            DB::table('artist_cases')->where('id',$id)->update(['status'=>'approved','approved_at'=>now(),'updated_at'=>now()]);
            Guard::audit($r,'legal.case_approved',$id);
        });return redirect('/admin/legal/'.$id)->with('status','Case approved. Artist access requires MFA.');
    }
}
