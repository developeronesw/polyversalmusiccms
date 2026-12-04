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
            $this->post('/logout')->assertRedirect('/login');
            $artist=new User(['name'=>'CI artist','username'=>'ciartist','email'=>'artist@example.test','password'=>'Testing-only-strong-password-123']); $artist->role='artist'; $artist->save();
            $this->actingAs($artist)->get('/admin')->assertForbidden();
            $this->get('/artist')->assertRedirect('/security');
            $this->post('/admin/settings',['name'=>'unauthorized','timezone'=>'UTC','currency'=>'USD'])->assertForbidden();
            $this->post('/admin/updates/check')->assertForbidden();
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
            $this->assertDatabaseHas('audit_events',['event'=>'settings.updated']);
        } finally {
            DB::disconnect('pgsql');
            File::deleteDirectory($path);
            // CI supplies a disposable database. No destructive cleanup against the configured server.
        }
    }
}
