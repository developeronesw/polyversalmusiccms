<?php
namespace App\Services;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
final class Checkout
{
    public function __construct(private StripeTest $stripe){}
    private function line(string $name,int $cents,int $quantity=1,bool $recurring=false):array{
        $price=['currency'=>'usd','unit_amount'=>$cents,'product_data'=>['name'=>$name]];
        if($recurring)$price['recurring']=['interval'=>'month'];
        return ['price_data'=>$price,'quantity'=>$quantity];
    }
    public function begin(User $user,string $kind,int $amount=0):string{
        abort_unless(StripeTest::configured()&&$user->hasVerifiedEmail(),403);
        $id=(string)Str::uuid();
        [$subtotal,$items,$lines,$shipping]=DB::transaction(function()use($user,$kind,$amount,$id){
            PaymentReview::lock();PaymentReview::assertUserClear($user->id);
            Commerce::wallet($user->id);
            $items=[];$lines=[];$shipping=0;
            if($kind==='wallet'){
                abort_unless(in_array($amount,[500,1000,2000,5000],true),422);
                $lines[]=$this->line('Polyversal test credits',$amount);$subtotal=$amount;
            }elseif($kind==='pass'){
                if(DB::table('stream_memberships')->where('user_id',$user->id)->whereIn('status',['active','past_due','incomplete','trialing'])->exists()||DB::table('commerce_orders')->where('user_id',$user->id)->where('kind','pass')->where('status','pending')->exists())throw ValidationException::withMessages(['checkout'=>'Manage your existing Stream Pass or pending checkout first.']);
                $subtotal=Commerce::PASS;$lines[]=$this->line('Polyversal Stream Pass',Commerce::PASS,1,true);
            }else{
                $cart=DB::table('cart_items')->where('user_id',$user->id)->orderBy('variant_id')->lockForUpdate()->get();
                if($cart->isEmpty()||$cart->count()>20)throw ValidationException::withMessages(['checkout'=>'Add between 1 and 20 merchandise items.']);
                $subtotal=0;
                foreach($cart as $row){
                    $v=DB::table('merch_variants as v')->join('merch_products as p','p.id','=','v.product_id')->join('artists as a','a.id','=','p.artist_id')->where('v.id',$row->variant_id)->where('v.active',true)->where('p.published',true)->where('a.active',true)->where('a.published',true)->lockForUpdate()->first(['v.id','v.size','v.stock','p.title','p.price_cents','p.shipping_cents','p.artist_id']);
                    if(!$v||$row->quantity<1||$row->quantity>10||$v->stock<$row->quantity)throw ValidationException::withMessages(['checkout'=>'An item is unavailable or has insufficient stock.']);
                    $subtotal+=$v->price_cents*$row->quantity;$shipping+=$v->shipping_cents*$row->quantity;
                    $items[]=['variant_id'=>$v->id,'artist_id'=>$v->artist_id,'title'=>$v->title,'size'=>$v->size,'quantity'=>$row->quantity,'unit_cents'=>$v->price_cents,'shipping_cents'=>$v->shipping_cents];
                    $lines[]=$this->line($v->title.' / '.$v->size,$v->price_cents,$row->quantity);
                    DB::table('merch_variants')->where('id',$v->id)->decrement('stock',$row->quantity);
                }
                DB::table('cart_items')->where('user_id',$user->id)->delete();
            }
            DB::table('commerce_orders')->insert(['id'=>$id,'user_id'=>$user->id,'kind'=>$kind,'subtotal_cents'=>$subtotal,'items'=>json_encode($items,JSON_THROW_ON_ERROR),'status'=>'pending','created_at'=>now(),'updated_at'=>now()]);
            return [$subtotal,$items,$lines,$shipping];
        });
        $origin=rtrim(InstallationState::read()['url'],'/');
        $data=['mode'=>$kind==='pass'?'subscription':'payment','payment_method_types'=>['card'],'line_items'=>$lines,'client_reference_id'=>$id,'metadata'=>['order_id'=>$id],'success_url'=>$origin.'/commerce/return?order='.$id,'cancel_url'=>$origin.'/commerce','customer_email'=>$user->email,'expires_at'=>time()+3600];
        if($kind==='pass')$data['subscription_data']=['metadata'=>['order_id'=>$id]];
        if($kind==='merch'){
            $data['automatic_tax']=['enabled'=>'true'];
            $data['shipping_address_collection']=['allowed_countries'=>['US']];
            $data['shipping_options']=[['shipping_rate_data'=>['type'=>'fixed_amount','fixed_amount'=>['amount'=>$shipping,'currency'=>'usd'],'display_name'=>'US shipping']]];
        }
        // Ambiguous provider failure retains the pending record/reservation for reconciliation, never guesses a refund.
        $session=$this->stripe->call('POST','/checkout/sessions',$data,'pv-'.$id);
        $sid=$session['id']??'';$url=$session['url']??'';
        if(!preg_match('/^cs_test_[A-Za-z0-9]+$/D',$sid)||!is_string($url)||parse_url($url,PHP_URL_SCHEME)!=='https'||parse_url($url,PHP_URL_HOST)!=='checkout.stripe.com')throw new \RuntimeException('Invalid checkout session.');
        DB::table('commerce_orders')->where('id',$id)->whereNull('stripe_session')->update(['stripe_session'=>$sid,'updated_at'=>now()]);
        return $url;
    }
    public function reconcile(string $sid,?int $user=null,?string $expectedOrder=null):void{
        if(!preg_match('/^cs_test_[A-Za-z0-9]+$/D',$sid))throw new \RuntimeException('Invalid test session.');
        $s=$this->stripe->call('GET','/checkout/sessions/'.$sid);
        $id=$s['client_reference_id']??null;
        if(!is_string($id)||!Str::isUuid($id)||($s['metadata']['order_id']??null)!==$id||($s['id']??null)!==$sid||($s['livemode']??null)!==false)return;
        if($expectedOrder!==null&&!hash_equals($expectedOrder,$id))throw ValidationException::withMessages(['session'=>'Stripe session does not belong to this order.']);
        $order=DB::table('commerce_orders')->where('id',$id)->first();
        if(!$order||($user!==null&&$order->user_id!==$user))return;
        $sub=null;
        if($order->kind==='pass'&&($s['payment_status']??null)==='paid'&&preg_match('/^sub_[A-Za-z0-9]+$/D',$s['subscription']??''))$sub=$this->stripe->call('GET','/subscriptions/'.$s['subscription']);
        DB::transaction(function()use($s,$sid,$id,$sub,$order){
            // Match lock order used at checkout creation (wallet, then order/inventory).
            PaymentReview::lock();
            Commerce::wallet($order->user_id);
            $o=DB::table('commerce_orders')->where('id',$id)->lockForUpdate()->first();
            if(!$o||$o->user_id!==$order->user_id||$o->status!=='pending'||($o->stripe_session!==null&&$o->stripe_session!==$sid))return;
            if(($s['status']??null)==='expired'){
                if($o->kind==='merch')foreach(json_decode($o->items,true) as $item)DB::table('merch_variants')->where('id',$item['variant_id'])->increment('stock',$item['quantity']);
                DB::table('commerce_orders')->where('id',$id)->update(['status'=>'expired','stripe_session'=>$sid,'updated_at'=>now()]);return;
            }
            if(($s['status']??null)!=='complete'||($s['payment_status']??null)!=='paid'||($s['currency']??null)!=='usd'||($s['amount_subtotal']??null)!==(int)$o->subtotal_cents||($s['mode']??null)!==($o->kind==='pass'?'subscription':'payment'))return;
            $total=$s['amount_total']??null;
            if(!is_int($total)||$total<$o->subtotal_cents||($o->kind!=='merch'&&$total!==(int)$o->subtotal_cents))return;
            if($o->kind==='merch'){
                $shipping=array_sum(array_map(fn($i)=>$i['shipping_cents']*$i['quantity'],json_decode($o->items,true)));
                if(($s['automatic_tax']['status']??null)!=='complete'||($s['total_details']['amount_shipping']??null)!==$shipping||$total!==$o->subtotal_cents+$shipping+($s['total_details']['amount_tax']??-1))return;
            }
            if($o->kind==='pass'){
                if(!$sub||!$this->validSubscription($sub,$id)||($sub['customer']??null)!==($s['customer']??null))return;
                $this->syncSubscription($sub,$o->user_id);
            }elseif($o->kind==='wallet'){
                Commerce::wallet($o->user_id);Commerce::entry($o->user_id,$o->subtotal_cents,'stripe:'.$id,'topup');
            }
            DB::table('commerce_orders')->where('id',$id)->update(['status'=>'paid','stripe_session'=>$sid,'payment_intent'=>$s['payment_intent']??null,'subscription_id'=>$o->kind==='pass'?$sub['id']:null,'total_cents'=>$total,'shipping'=>$o->kind==='merch'?json_encode($s['collected_information']['shipping_details']??$s['shipping_details']??null):null,'updated_at'=>now()]);
        });
    }
    private function validSubscription(array $s,string $order):bool{
        $items=$s['items']['data']??[];$item=$items[0]??[];
        return ($s['livemode']??null)===false&&($s['metadata']['order_id']??null)===$order&&count($items)===1&&($item['quantity']??null)===1&&($item['price']['unit_amount']??null)===Commerce::PASS&&($item['price']['currency']??null)==='usd'&&($item['price']['recurring']['interval']??null)==='month'&&($item['price']['recurring']['interval_count']??null)===1&&is_int($item['current_period_end']??null)&&preg_match('/^sub_[A-Za-z0-9]+$/D',$s['id']??'')&&preg_match('/^cus_[A-Za-z0-9]+$/D',$s['customer']??'');
    }
    private function syncSubscription(array $s,int $user):void{
        $current=DB::table('stream_memberships')->where('user_id',$user)->lockForUpdate()->first();
        if($current&&$current->subscription_id!==$s['id']&&in_array($current->status,['active','past_due','incomplete','trialing'],true))throw new \RuntimeException('Conflicting subscription requires reconciliation.');
        DB::table('stream_memberships')->updateOrInsert(['user_id'=>$user],['subscription_id'=>$s['id'],'customer_id'=>$s['customer'],'status'=>$s['status'],'expires_at'=>\Illuminate\Support\Carbon::createFromTimestamp($s['items']['data'][0]['current_period_end']),'updated_at'=>now(),'created_at'=>now()]);
    }
    public function subscription(string $id):void{
        if(!preg_match('/^sub_[A-Za-z0-9]+$/D',$id))return;
        $s=$this->stripe->call('GET','/subscriptions/'.$id);$order=$s['metadata']['order_id']??null;
        if(!is_string($order)||!Str::isUuid($order)||!$this->validSubscription($s,$order)||$s['id']!==$id)return;
        DB::transaction(function()use($s,$order,$id){
            $o=DB::table('commerce_orders')->where('id',$order)->where('kind','pass')->where('status','paid')->lockForUpdate()->first();
            if(!$o)return;
            $m=DB::table('stream_memberships')->where('user_id',$o->user_id)->where('subscription_id',$id)->lockForUpdate()->first();
            if($m&&($o->subscription_id===null||$o->subscription_id===$id)){
                if($o->subscription_id===null)DB::table('commerce_orders')->where('id',$order)->update(['subscription_id'=>$id]);
                $this->syncSubscription($s,$o->user_id);
            }
        });
    }
    public function portal(User $user):string{
        $m=DB::table('stream_memberships')->where('user_id',$user->id)->first();abort_unless($m,404);
        $s=$this->stripe->call('POST','/billing_portal/sessions',['customer'=>$m->customer_id,'return_url'=>rtrim(InstallationState::read()['url'],'/').'/commerce']);
        $url=$s['url']??'';abort_unless(parse_url($url,PHP_URL_SCHEME)==='https'&&parse_url($url,PHP_URL_HOST)==='billing.stripe.com',503);return $url;
    }
}
