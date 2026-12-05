<?php
namespace App\Services;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
final class Commerce
{
    public const SONG=5; public const ALBUM=50; public const PASS=999;
    public static function enabled():bool{return config('polyversal.commerce_test')===true&&(\App\Models\Setting::read('site',[])['currency']??null)==='USD';}
    public static function wallet(int $user):object{
        DB::table('wallets')->insertOrIgnore(['user_id'=>$user,'balance_cents'=>0,'created_at'=>now(),'updated_at'=>now()]);
        return DB::table('wallets')->where('user_id',$user)->lockForUpdate()->first();
    }
    // Caller owns transaction and wallet row lock. Ledger references are unique.
    public static function entry(int $user,int $amount,string $reference,string $kind,?int $artist=null):void{
        if(DB::table('wallet_entries')->where('reference',$reference)->exists())return;
        $w=self::wallet($user);
        if($w->balance_cents+$amount<0)throw ValidationException::withMessages(['wallet'=>'Insufficient credits. Add funds first.']);
        DB::table('wallet_entries')->insert(['user_id'=>$user,'amount_cents'=>$amount,'reference'=>$reference,'kind'=>$kind,'artist_id'=>$artist,'created_at'=>now(),'updated_at'=>now()]);
        DB::table('wallets')->where('user_id',$user)->update(['balance_cents'=>$w->balance_cents+$amount,'updated_at'=>now()]);
    }
    public static function pass(int $user):bool{
        return self::enabled()&&!PaymentReview::held($user)&&DB::table('stream_memberships')->where('user_id',$user)->where('status','active')->where('expires_at','>',now())->exists();
    }
    public static function track(int $id):?object{
        return PublicMusic::tracks()->where('t.id',$id)->first(['t.id','t.title','t.release_id','t.stream_id','t.master_id','t.download_cents','t.duration_ms','t.is_beat','t.license_terms','r.artist_id','r.stream_pass','r.download_cents as album_cents']);
    }
    public static function owns(int $user,int $track):bool{return self::enabled()&&!PaymentReview::held($user)&&DB::table('music_purchases')->where('user_id',$user)->where('track_id',$track)->exists();}
    public static function allows(User $user,object $track):bool{
        if($user->hasAnyRole(['owner','administrator','moderator','artist','producer']))return true;
        if(!self::enabled()||PaymentReview::held($user->id))return false;
        return self::owns($user->id,$track->id)||($track->stream_pass&&self::pass($user->id))||DB::table('stream_grants')->where('user_id',$user->id)->where('expires_at','>',now())->where(fn($q)=>$q->where(fn($s)=>$s->where('scope','track')->where('target_id',$track->id))->orWhere(fn($s)=>$s->where('scope','album')->where('target_id',$track->release_id)))->exists();
    }
    public static function unlock(User $user,string $scope,int $id):void{
        abort_unless(self::enabled()&&$user->hasVerifiedEmail(),403);
        DB::transaction(function()use($user,$scope,$id){
            PaymentReview::lock();PaymentReview::assertUserClear($user->id);
            self::wallet($user->id);
            $track=$scope==='track'?self::track($id):null;
            $release=PublicMusic::releases()->where('r.id',$scope==='track'?($track->release_id??0):$id)->first(['r.id','r.artist_id','r.stream_pass']);
            abort_unless($release&&($scope==='album'||$track&&$track->stream_id),404);
            if($scope==='album'){
                $all=DB::table('tracks')->where('release_id',$id);
                if(!(clone $all)->exists()||(clone $all)->whereNull('stream_id')->exists())throw ValidationException::withMessages(['wallet'=>'This album is not ready for full streaming.']);
            }
            if(($scope==='track'&&self::allows($user,$track))||($scope==='album'&&($release->stream_pass&&self::pass($user->id)||$user->hasAnyRole(['owner','administrator','moderator','artist','producer']))))return;
            if(DB::table('stream_grants')->where(['user_id'=>$user->id,'scope'=>$scope,'target_id'=>$id])->where('expires_at','>',now())->exists())return;
            self::entry($user->id,-($scope==='track'?self::SONG:self::ALBUM),'stream:'.Str::uuid(),'stream_'.$scope,$release->artist_id);
            DB::table('stream_grants')->updateOrInsert(['user_id'=>$user->id,'scope'=>$scope,'target_id'=>$id],['expires_at'=>now()->addHours(24)]);
        });
    }
    public static function purchase(User $user,string $scope,int $id,?int $expected=null,?string $licenseHash=null):void{
        abort_unless(self::enabled()&&$user->hasVerifiedEmail(),403);
        DB::transaction(function()use($user,$scope,$id,$expected,$licenseHash){
            PaymentReview::lock();PaymentReview::assertUserClear($user->id);
            self::wallet($user->id);
            $t=$scope==='track'?self::track($id):null;
            $release=PublicMusic::releases()->where('r.id',$scope==='track'?($t->release_id??0):$id)->first(['r.id','r.artist_id','r.download_cents']);
            abort_unless($release&&($scope==='album'||$t),404);
            if($scope==='album'&&DB::table('tracks')->where('release_id',$release->id)->where('is_beat',true)->exists())throw ValidationException::withMessages(['wallet'=>'Buy beat licenses individually to review their terms.']);
            $terms=null;
            if($t&&$t->is_beat&&!self::owns($user->id,$id)){
                $terms=$t->license_terms;
                if(!$terms||!$licenseHash||!hash_equals(hash('sha256',$terms),$licenseHash))throw ValidationException::withMessages(['wallet'=>'Review and accept the current beat license before purchasing.']);
            }
            $price=$scope==='track'?$t->download_cents:$release->download_cents;
            if($price===null||$price<1)throw ValidationException::withMessages(['wallet'=>'Download not offered for sale.']);
            $ids=$scope==='track'?[$id]:PublicMusic::tracks()->where('r.id',$id)->pluck('t.id')->all();
            $missing=array_values(array_filter($ids,fn($track)=>!self::owns($user->id,$track)));
            if(!$missing)return;
            if(self::pass($user->id))$price=max(1,intdiv($price*80+99,100));
            if($expected!==null&&$price!==$expected)throw ValidationException::withMessages(['wallet'=>'The price changed. Refresh this release before buying.']);
            $ref='purchase:'.Str::uuid();
            self::entry($user->id,-$price,$ref,'purchase_'.$scope,$release->artist_id);
            foreach($missing as $track)DB::table('music_purchases')->insert(['user_id'=>$user->id,'track_id'=>$track,'reference'=>$ref,'license_terms'=>$terms,'created_at'=>now(),'updated_at'=>now()]);
        });
    }
}
