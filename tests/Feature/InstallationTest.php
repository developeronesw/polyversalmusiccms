<?php
namespace Tests\Feature;
use App\Models\Setting;
use App\Models\User;
use App\Services\InstallationState;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\File;
use Tests\TestCase;
class InstallationTest extends TestCase
{
    public function test_fresh_install_and_permissions(): void
    {
        // Explicitly require a disposable CI database; never mutate an arbitrary configured database.
        $database=getenv('POLYVERSAL_TEST_DATABASE');
        if ($database!=='polyversal_ci') $this->markTestSkipped('Set POLYVERSAL_TEST_DATABASE=polyversal_ci for a fresh disposable PostgreSQL database.');
        $this->withoutVite();
        $path=sys_get_temp_dir().'/polyversal-ci-'.bin2hex(random_bytes(12));
        mkdir($path,0700,true);
        config(['polyversal.data_path'=>$path,'database.default'=>'pgsql']);
        $key=bin2hex(random_bytes(32));
        file_put_contents($path.'/setup-key.hash',hash('sha256',$key));
        try {
            $this->get('/')->assertRedirect('/setup');
            $this->get('/setup')->assertOk();
            $this->get('/admin')->assertRedirect('/setup');
            $data=['setup_key'=>'invalid','site_name'=>'CI label','site_url'=>'https://www.polyversalmusic.com','timezone'=>'America/New_York','currency'=>'USD','name'=>'Test Owner','username'=>'ciowner','email'=>'owner@example.test','password'=>'Testing-only-strong-password-123','password_confirmation'=>'Testing-only-strong-password-123','db_host'=>getenv('POLYVERSAL_TEST_HOST')?:'127.0.0.1','db_port'=>5432,'db_name'=>$database,'db_user'=>getenv('POLYVERSAL_TEST_USER')?:'polyversal','db_password'=>getenv('POLYVERSAL_TEST_PASSWORD')?:''];
            $this->from('/setup')->post('/setup',$data)->assertSessionHasErrors('setup_key');
            $this->assertFalse(InstallationState::installed());
            $data['setup_key']=$key;
            $this->from('/setup')->post('/setup',$data)->assertSessionHasNoErrors()->assertRedirect('/login');
            $this->assertTrue(InstallationState::installed());
            $this->assertFileDoesNotExist($path.'/setup-key.hash');
            $this->assertSame('CI label',Setting::read('site')['name']);
            $owner=User::where('username','ciowner')->firstOrFail();
            $this->assertSame('owner',$owner->role);
            $this->assertTrue(Hash::check($data['password'],$owner->password));
            $this->get('/setup')->assertNotFound();
            $this->post('/setup',$data)->assertNotFound();
            $this->get('/admin')->assertRedirect('/login');
            $this->post('/login',['identity'=>'ciowner','password'=>$data['password']])->assertRedirect('/security');
            $this->get('/admin')->assertRedirect('/security');
            $this->get('/security')->assertOk();
            $secret=session('mfa_enrollment_secret');
            $this->post('/security/verify',['password'=>$data['password'],'code'=>\App\Services\Totp::code($secret,intdiv(time(),30))])->assertRedirect('/security');
            $this->get('/security')->assertOk();
            $this->get('/admin')->assertOk();
            $this->from('/admin/settings')->post('/admin/settings',['name'=>'Changed label','timezone'=>'UTC','currency'=>'USD'])->assertSessionHasNoErrors()->assertRedirect('/admin/settings');
            $this->assertSame('Changed label',Setting::read('site')['name']);
            Http::fake(['api.github.com/*'=>Http::response(['tag_name'=>'v1.0.0','draft'=>false,'prerelease'=>false],200)]);
            $this->from('/admin/updates')->post('/admin/updates/check')->assertRedirect('/admin/updates')->assertSessionHas('update_result.status','available');
            // Signed, synthetic package metadata; no deployment service is executed in this test.
            $signer=openssl_pkey_new(['private_key_bits'=>2048,'private_key_type'=>OPENSSL_KEYTYPE_RSA]);
            file_put_contents($path.'/update-public.pem',openssl_pkey_get_details($signer)['key']);
            mkdir($path.'/updates',0700);
            $archive=$path.'/fixture.zip';
            $zip=new \ZipArchive();
            $this->assertTrue($zip->open($archive,\ZipArchive::CREATE|\ZipArchive::OVERWRITE));
            foreach(['index.php'=>'<?php','vendor/autoload.php'=>'<?php','public/build/manifest.json'=>'{}','VERSION'=>'1.0.0'] as $entry=>$body) $zip->addFromString($entry,$body);
            $zip->close();
            $digest=hash_file('sha256',$archive);
            $stage=$path.'/updates/verified-1.0.0-'.$digest.'.zip';
            rename($archive,$stage);
            $manifest=json_encode(['repository'=>'developeronesw/polyversalmusiccms','version'=>'1.0.0','file'=>'PolyversalMusicCMS-1.0.0.zip','size'=>filesize($stage),'sha256'=>$digest],JSON_THROW_ON_ERROR);
            openssl_sign($manifest,$signature,$signer,OPENSSL_ALGO_SHA256);
            file_put_contents($stage.'.manifest',$manifest);
            file_put_contents($stage.'.sig',base64_encode($signature));
            $approval=['version'=>'1.0.0','sha256'=>$digest,'password'=>$data['password']];
            $this->from('/admin/updates')->post('/admin/updates/activate',$approval)->assertSessionHasErrors('version');
            config(['polyversal.managed_updates'=>true]);
            $this->from('/admin/updates')->post('/admin/updates/activate',array_replace($approval,['password'=>'wrong']))->assertSessionHasErrors('password');
            $this->from('/admin/updates')->post('/admin/updates/activate',$approval)->assertSessionHasNoErrors()->assertRedirect('/admin/updates');
            $record=Setting::read('upgrade_request');
            $this->assertSame('pending',$record['status']);
            $this->assertSame($owner->id,$record['actor']);
            $this->assertSame($digest,$record['sha256']);
            $this->assertNull(\App\Services\UpgradeRequests::claim('1.0.0',str_repeat('0',64)));
            $claim=\App\Services\UpgradeRequests::claim('1.0.0',$digest);
            $this->assertSame($record['id'],$claim['id']);
            $this->assertSame('running',Setting::read('upgrade_request')['status']);
            $this->assertNull(\App\Services\UpgradeRequests::claim('1.0.0',$digest));
            \App\Services\UpgradeRequests::finish($record['id'],'completed');
            $this->assertSame('completed',Setting::read('upgrade_request')['status']);
            $this->assertNull(\App\Services\UpgradeRequests::claim('1.0.0',$digest));
            $this->assertDatabaseHas('audit_events',['event'=>'update.activation_requested']);
            $this->assertDatabaseHas('audit_events',['event'=>'update.completed']);
            // Catalog: real owner creates a published AI profile and private human profile.
            $this->from('/admin/catalog')->post('/admin/catalog/artists',['name'=>'QA Public Artist','slug'=>'qa-public','kind'=>'ai','published'=>true,'active'=>true])->assertSessionHasNoErrors()->assertRedirect('/admin/catalog');
            $publicId=DB::table('artists')->where('slug','qa-public')->value('id');
            $this->from('/admin/catalog')->post('/admin/catalog/artists',['name'=>'QA Private Artist','slug'=>'qa-private','kind'=>'human','published'=>false,'active'=>true])->assertSessionHasNoErrors();
            $privateId=DB::table('artists')->where('slug','qa-private')->value('id');
            $png=base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+jWZkAAAAASUVORK5CYII=');
            $this->from('/admin/catalog?view=media')->post('/admin/catalog/artwork',['artist_id'=>$publicId,'file'=>\Illuminate\Http\UploadedFile::fake()->createWithContent('cover.png',$png)])->assertSessionHasNoErrors();
            $art=DB::table('media_assets')->where('artist_id',$publicId)->first();
            $this->assertNotNull($art);
            $this->get('/artwork/'.$art->id)->assertNotFound();
            $this->from('/admin/catalog')->post('/admin/catalog/artists/'.$publicId,['name'=>'QA Public Artist','slug'=>'qa-public','artwork_id'=>$art->id,'published'=>true])->assertSessionHasNoErrors();
            $this->get('/artwork/'.$art->id)->assertOk();
            $this->from('/admin/catalog')->post('/admin/catalog/artists/'.$privateId,['name'=>'QA Private Artist','slug'=>'qa-private','artwork_id'=>$art->id])->assertSessionHasErrors('artwork_id');
            $this->from('/admin/catalog?view=releases')->post('/admin/catalog/releases',['artist_id'=>$publicId,'title'=>'Private Draft','slug'=>'private-draft','kind'=>'album','status'=>'published'])->assertSessionHasNoErrors();
            $this->assertDatabaseHas('releases',['artist_id'=>$publicId,'title'=>'Private Draft','status'=>'draft']);
            $this->get('/artists/qa-public')->assertOk()->assertSee('QA Public Artist');
            $this->get('/artists/qa-private')->assertNotFound();
            $this->get('/')->assertOk()->assertDontSee('Private Draft')->assertDontSee('QA Private Artist');
            // Email verification is opt-in for the first owner when SMTP is not configured.
            $verification=\Illuminate\Support\Facades\URL::temporarySignedRoute('verification.verify',now()->addMinutes(10),['id'=>$owner->id,'hash'=>sha1($owner->email)],absolute:false);
            $this->get('/verify-email/'.$owner->id.'/invalid')->assertForbidden();
            $this->get($verification)->assertRedirect('/verify-email');
            $this->assertNotNull($owner->fresh()->email_verified_at);
            $secondary=new User(['name'=>'CI dual role','username'=>'cidual','email'=>'dual@example.test','password'=>'Testing-only-strong-password-123']); $secondary->role='artist'; $secondary->save();
            $this->get('/admin/users')->assertOk();
            $this->from('/admin/users')->post('/admin/users/'.$secondary->id.'/roles',['primary'=>'artist','roles'=>['administrator','producer']])->assertSessionHasNoErrors()->assertRedirect('/admin/users');
            $this->assertTrue($secondary->fresh()->hasAnyRole(['administrator']));
            $this->assertTrue($secondary->fresh()->hasRole('artist'));
            $this->from('/admin/users')->post('/admin/users/'.$secondary->id.'/roles',['primary'=>'artist','roles'=>['owner']])->assertSessionHasErrors('roles.0');
            $this->from('/admin/users')->post('/admin/users/'.$secondary->id.'/roles',['primary'=>'artist','roles'=>[]])->assertSessionHasNoErrors()->assertRedirect('/admin/users');
            $this->assertFalse($secondary->fresh()->hasRole('administrator'));
            $this->assertTrue($secondary->fresh()->hasRole('artist'));
            $this->post('/logout')->assertRedirect('/login');
            $artist=new User(['name'=>'CI artist','username'=>'ciartist','email'=>'artist@example.test','password'=>'Testing-only-strong-password-123']); $artist->role='artist'; $artist->save();
            $this->actingAs($artist)->get('/admin')->assertForbidden();
            $this->post('/admin/catalog/artists',['name'=>'Unauthorized','slug'=>'unauthorized'])->assertStatus(302);
            // Simulate verified MFA for this synthetic test account to exercise ownership gates.
            $artist->mfa_secret=\App\Services\Totp::secret(); $artist->mfa_version=1; $artist->save();
            $this->actingAs($artist->fresh())->withSession(['mfa_verified'=>[$artist->id,1]]);
            DB::table('artists')->where('id',$privateId)->update(['user_id'=>$artist->id]);
            $this->get('/artist/catalog')->assertOk()->assertSee('QA Private Artist')->assertDontSee('QA Public Artist');
            $this->get('/admin/catalog')->assertForbidden();
            $this->get('/artist/catalog/artwork/'.$art->id)->assertNotFound();
            $this->post('/artist/catalog/releases',['artist_id'=>$publicId,'title'=>'Unauthorized','slug'=>'unauthorized','kind'=>'single'])->assertNotFound();
            $this->post('/artist/catalog/artists/'.$privateId,['name'=>'QA Private Artist','slug'=>'qa-private','published'=>true])->assertForbidden();
            $this->from('/artist/catalog')->post('/artist/catalog/releases',['artist_id'=>$privateId,'title'=>'Own Draft','slug'=>'own-draft','kind'=>'single'])->assertSessionHasNoErrors();
            $this->assertDatabaseHas('releases',['artist_id'=>$privateId,'title'=>'Own Draft','status'=>'draft']);
            $this->withSession(['mfa_verified'=>null]);
            $this->get('/artist')->assertRedirect('/security');
            $this->post('/admin/settings',['name'=>'unauthorized','timezone'=>'UTC','currency'=>'USD'])->assertForbidden();
            $this->post('/admin/updates/check')->assertForbidden();
            $this->post('/admin/updates/activate',$approval)->assertForbidden();
            $this->post('/logout')->assertRedirect('/login');
            $moderator=new User(['name'=>'CI moderator','username'=>'cimod','email'=>'mod@example.test','password'=>'Testing-only-strong-password-123']); $moderator->role='moderator'; $moderator->save();
            $this->actingAs($moderator)->get('/admin')->assertRedirect('/security');
            $this->get('/security')->assertOk();
            $secret=session('mfa_enrollment_secret');
            $this->post('/security/verify',['password'=>'Testing-only-strong-password-123','code'=>\App\Services\Totp::code($secret,intdiv(time(),30))])->assertRedirect('/security');
            $this->get('/admin')->assertOk();
            $this->get('/admin/settings')->assertForbidden();
            $this->post('/admin/updates/check')->assertForbidden();
            $this->assertSame('Changed label',Setting::read('site')['name']);
            $this->get('/admin/users')->assertForbidden();
            $this->post('/logout')->assertRedirect('/login');
            $token=\Illuminate\Support\Facades\Password::createToken($owner->fresh());
            $newPassword='Testing-only-Reset-Owner-67890';
            $this->from('/reset-password/'.$token)->post('/reset-password',['token'=>$token,'email'=>$owner->email,'password'=>$newPassword,'password_confirmation'=>$newPassword])->assertSessionHasNoErrors()->assertRedirect('/login');
            $this->assertTrue(Hash::check($newPassword,$owner->fresh()->password));
            $this->assertNotNull($owner->fresh()->mfa_secret);
            $this->from('/reset-password/'.$token)->post('/reset-password',['token'=>$token,'email'=>$owner->email,'password'=>$data['password'],'password_confirmation'=>$data['password']])->assertSessionHasErrors('email');
            $this->post('/login',['identity'=>'ciowner','password'=>$newPassword])->assertRedirect('/security');
            $this->get('/admin')->assertRedirect('/security');
            $this->assertDatabaseHas('audit_events',['event'=>'settings.updated']);
            $this->assertDatabaseHas('audit_events',['event'=>'user.roles_updated']);
            $this->assertDatabaseHas('audit_events',['event'=>'auth.password_reset']);
            $this->post('/logout')->assertRedirect('/login');
            // Two previous successful logins share only the login limiter; five subsequent attempts exceed six.
            for($i=0;$i<4;$i++) $this->from('/login')->post('/login',['identity'=>'unknown','password'=>'wrong-password'])->assertSessionHasErrors('identity');
            $this->post('/login',['identity'=>'unknown','password'=>'wrong-password'])->assertStatus(429);
            // A login lockout must not block password recovery.
            $this->from('/forgot-password')->post('/forgot-password',['email'=>'unknown@example.test'])->assertRedirect('/forgot-password');
        } finally {
            DB::disconnect('pgsql');
            File::deleteDirectory($path);
            // CI supplies a disposable database. No destructive cleanup against the configured server.
        }
    }
}
