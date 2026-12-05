<?php
namespace App\Http\Controllers;
use App\Models\Setting;
use App\Services\{CatalogAccess,Commerce,MediaStorage};
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
final class MerchController
{
    private function products(){return DB::table('merch_products as p')->join('artists as a','a.id','=','p.artist_id')->where('p.published',true)->where('a.active',true)->where('a.published',true);}
    public function store(){
        $products=$this->products()->orderByDesc('p.id')->paginate(24,['p.*','a.name as artist']);
        foreach($products->items() as $p){$p->gallery=json_decode($p->gallery,true);$p->variants=DB::table('merch_variants')->where('product_id',$p->id)->where('active',true)->get(['id','size','stock']);}
        return Inertia::render('Store',['site'=>Setting::read('site',[]),'products'=>$products,'enabled'=>Commerce::enabled()]);
    }
    public function image(int $id,int $asset,MediaStorage $storage){
        $p=$this->products()->where('p.id',$id)->first(['p.artist_id','p.artwork_id','p.gallery']);abort_unless($p,404);
        abort_unless(in_array($asset,array_merge([$p->artwork_id],json_decode($p->gallery,true)),true),404);
        $m=DB::table('media_assets')->where('id',$asset)->where('artist_id',$p->artist_id)->where('kind','artwork')->whereIn('mime',['image/jpeg','image/png','image/webp'])->first();abort_unless($m,404);
        $stream=$storage->read($m->artist_id,$m->object_id);
        return response()->stream(function()use($stream){try{fpassthru($stream);}finally{fclose($stream);}},200,['Content-Type'=>$m->mime,'Cache-Control'=>'private, no-store','X-Content-Type-Options'=>'nosniff']);
    }
    public function index(Request $r){
        $label=$r->is('admin/*');$artists=CatalogAccess::artists($r->user(),$label)->orderBy('name')->limit(200)->get(['id','name']);
        $products=DB::table('merch_products')->whereIn('artist_id',$artists->pluck('id'))->orderByDesc('id')->paginate(30);
        foreach($products->items() as $p){$p->gallery=json_decode($p->gallery,true);$p->variants=DB::table('merch_variants')->where('product_id',$p->id)->get(['id','size','stock','active']);}
        return Inertia::render('MerchStudio',['artists'=>$artists,'products'=>$products,'assets'=>DB::table('media_assets')->whereIn('artist_id',$artists->pluck('id'))->where('kind','artwork')->orderByDesc('id')->limit(200)->get(['id','artist_id','filename']),'label'=>$label]);
    }
    public function save(Request $r,?int $id=null){
        // Authorize before returning form validation information.
        CatalogAccess::artists($r->user(),$r->is('admin/*'));
        $v=$r->validate(['artist_id'=>'required|integer|min:1','title'=>'required|string|max:180','description'=>'nullable|string|max:5000','price_cents'=>'required|integer|min:50|max:1000000','shipping_cents'=>'required|integer|min:0|max:100000','artwork_id'=>'nullable|integer|min:1','gallery'=>'present|array|max:8','gallery.*'=>'integer|min:1|distinct','published'=>'required|boolean','variants'=>'required|array|min:1|max:40','variants.*'=>'array:size,stock,active','variants.*.size'=>'required|string|max:32|distinct','variants.*.stock'=>'required|integer|min:0|max:100000','variants.*.active'=>'required|boolean']);
        $artist=CatalogAccess::artist($r->user(),$r->is('admin/*'),(int)$v['artist_id']);
        $ids=array_values(array_unique(array_map('intval',array_filter(array_merge([$v['artwork_id']??null],$v['gallery'])))));
        if(DB::table('media_assets')->where('artist_id',$artist->id)->where('kind','artwork')->whereIn('id',$ids)->count()!==count($ids))throw ValidationException::withMessages(['artwork_id'=>'Select only artwork belonging to this artist.']);
        if($v['published']&&(!$artist->active||!$artist->published||empty($v['artwork_id'])))throw ValidationException::withMessages(['published'=>'A public artist and main image are required.']);
        $variants=$v['variants'];unset($v['variants']);$v['gallery']=json_encode(array_map('intval',$v['gallery']),JSON_THROW_ON_ERROR);
        DB::transaction(function()use($r,$v,$id,$artist,$variants){
            CatalogAccess::artist($r->user(),$r->is('admin/*'),$artist->id);
            if($id!==null){
                $p=DB::table('merch_products')->where('id',$id)->where('artist_id',$artist->id)->lockForUpdate()->first();abort_unless($p,404);
                // Stock is available stock. Never overwrite stock while a pending reservation exists.
                $existing=DB::table('merch_variants')->where('product_id',$id)->lockForUpdate()->get();
                $pending=DB::table('commerce_orders')->where('kind','merch')->where('status','pending')->get(['items']);
                foreach($pending as $order)foreach(json_decode($order->items,true) as $item)if($existing->contains('id',$item['variant_id']))throw ValidationException::withMessages(['variants'=>'Resolve pending orders before changing this product.']);
                DB::table('merch_products')->where('id',$id)->update($v+['updated_at'=>now()]);
            }else $id=DB::table('merch_products')->insertGetId($v+['created_at'=>now(),'updated_at'=>now()]);
            DB::table('merch_variants')->where('product_id',$id)->update(['active'=>false]);
            foreach($variants as $variant)DB::table('merch_variants')->updateOrInsert(['product_id'=>$id,'size'=>$variant['size']],['stock'=>$variant['stock'],'active'=>$variant['active']]);
            DB::table('audit_events')->insert(['user_id'=>$r->user()->id,'event'=>'merch.product_saved','details'=>json_encode(['record'=>$id]),'created_at'=>now()]);
        });
        return back()->with('status','Merchandise saved.');
    }
    public function cart(Request $r){
        $items=DB::table('cart_items as c')->join('merch_variants as v','v.id','=','c.variant_id')->join('merch_products as p','p.id','=','v.product_id')->where('c.user_id',$r->user()->id)->get(['v.id','v.size','v.stock','p.title','p.price_cents','p.shipping_cents','c.quantity']);
        return Inertia::render('Cart',['site'=>Setting::read('site',[]),'items'=>$items,'enabled'=>Commerce::enabled(),'checkoutReady'=>\App\Services\StripeTest::configured(),'verified'=>$r->user()->hasVerifiedEmail()]);
    }
    public function change(Request $r){
        abort_unless(Commerce::enabled(),403);
        $v=$r->validate(['variant_id'=>'required|integer|min:1','quantity'=>'required|integer|min:0|max:10']);
        DB::transaction(function()use($r,$v){
            Commerce::wallet($r->user()->id);
            if((int)$v['quantity']===0){DB::table('cart_items')->where('user_id',$r->user()->id)->where('variant_id',$v['variant_id'])->delete();return;}
            $variant=$this->products()->join('merch_variants as v','v.product_id','=','p.id')->where('v.id',$v['variant_id'])->where('v.active',true)->first(['v.stock']);
            if(!$variant||$variant->stock<$v['quantity'])throw ValidationException::withMessages(['quantity'=>'Insufficient available stock.']);
            DB::table('cart_items')->updateOrInsert(['user_id'=>$r->user()->id,'variant_id'=>$v['variant_id']],['quantity'=>$v['quantity']]);
        });
        return back()->with('status','Cart updated.');
    }
    public function orders(Request $r){
        abort_unless($r->user()->hasAnyRole(['owner','administrator']),403);
        $orders=DB::table('commerce_orders')->where('kind','merch')->orderByDesc('created_at')->paginate(30);
        foreach($orders->items() as $o){$o->items=json_decode($o->items,true);$o->shipping=json_decode($o->shipping??'null',true);}
        return Inertia::render('Orders',['orders'=>$orders]);
    }
    public function fulfill(Request $r,string $id){
        abort_unless($r->user()->hasAnyRole(['owner','administrator']),403);
        abort_unless(Commerce::enabled(),403);
        DB::transaction(function()use($r,$id){
            \App\Services\PaymentReview::lock();\App\Services\PaymentReview::assertSettlementClear();
            abort_unless(DB::table('commerce_orders')->where('id',$id)->where('kind','merch')->where('status','paid')->update(['status'=>'fulfilled','updated_at'=>now()]),409);
            DB::table('audit_events')->insert(['user_id'=>$r->user()->id,'event'=>'merch.test_fulfilled','details'=>json_encode(['record'=>$id]),'created_at'=>now()]);
        });
        return back()->with('status','Order marked fulfilled.');
    }
}
