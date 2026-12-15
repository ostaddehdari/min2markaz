<?php
namespace Tests\Feature;

use App\Models\{Centre,Role,User};
use App\Voip\{AppointmentResolver,PhoneNumbers,SmartApiPayload,SmartCommands};
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\{Crypt,DB};
use Tests\TestCase;

final class Voip0450Test extends TestCase
{
    use RefreshDatabase;

    public function test_sip_command_rejects_injection(): void
    {
        $this->assertStringContainsString("SetExten ('201')",SmartCommands::routeTo('201')['commands']);
        $this->expectException(\InvalidArgumentException::class);
        SmartCommands::routeTo("201'); System('hack');");
    }

    public function test_phone_numbers_support_persian_and_international_notation(): void
    {
        $this->assertContains('09123456789',PhoneNumbers::variants('+989123456789'));
        $this->assertContains('09123456789',PhoneNumbers::variants('۰۹۱۲۳۴۵۶۷۸۹'));
        $this->assertSame([],PhoneNumbers::variants('invalid'));
    }

    public function test_smart_api_accepts_simotel_app_data(): void
    {
        $request=Request::create('/api/voip','POST',['app_data'=>json_encode([
            'app_name'=>'ensha_entry','src'=>'+989123456789','unique_id'=>'abc_15',
        ])]);
        $this->assertSame(['phase'=>'ensha_entry','src'=>'+989123456789','unique_id'=>'abc_15'],
            SmartApiPayload::fromRequest($request));
    }

    public function test_centre_one_line_is_preconfigured_without_plaintext_password(): void
    {
        if (!DB::table('centres')->where('id',1)->exists()) {
            $this->markTestSkipped('No seeded centre 1 in this test fixture');
        }
        $row=DB::table('voip_centre_settings')->where('centre_id',1)->first();
        $this->assertNotNull($row);
        $this->assertSame('+982191097135',$row->did);
        $this->assertSame('ngn.pishgaman.net',$row->trunk_server);
        $this->assertNull($row->trunk_password_enc);
        $this->assertFalse((bool)$row->enabled);
        $this->assertGreaterThan(30,strlen(Crypt::decryptString($row->webhook_token_enc)));
        $this->assertNotSame(Crypt::decryptString($row->webhook_token_enc),Crypt::decryptString($row->event_token_enc));
    }

    public function test_legacy_tokenized_webhook_routes_are_retired(): void
    {
        $centre=Centre::where('code','ENSHA-MAIN')->firstOrFail();
        $this->post('/api/voip/centres/'.$centre->id.'/smart-api/invalid',[
            'src'=>'09123456789','unique_id'=>'t1',
        ])->assertNotFound();
        $this->post('/api/voip/centres/'.$centre->id.'/event/invalid',[
            'call_id'=>'t1','event'=>'no_answer', 'ring_seconds'=>60,'disconnect_reason'=>'timeout',
        ])->assertNotFound();
    }

    public function test_wrong_number_cannot_match_appointments(): void
    {
        $centre=Centre::where('code','ENSHA-MAIN')->firstOrFail();
        $this->assertSame('unknown',app(AppointmentResolver::class)->match($centre->id,'000')['state']);
    }
}
