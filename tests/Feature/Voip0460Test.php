<?php

namespace Tests\Feature;

use App\Models\Centre;
use App\Voip\{SmartCommands,VoipWebhookGuard,ShiftRoster};
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

final class Voip0460Test extends TestCase
{
    use RefreshDatabase;

    public function test_allowed_pbx_ipv4_and_ipv6_cidr_addresses(): void
    {
        $this->assertTrue(VoipWebhookGuard::ipAllowed('203.0.113.17', "203.0.113.0/24\n2001:db8:abcd::/48"));
        $this->assertFalse(VoipWebhookGuard::ipAllowed('203.0.114.1', '203.0.113.0/24'));
        $this->assertTrue(VoipWebhookGuard::ipAllowed('2001:db8:abcd::25','2001:db8:abcd::/48'));
        $this->assertFalse(VoipWebhookGuard::validList('0.0.0.0/0'));
        $this->assertFalse(VoipWebhookGuard::validList('malicious-host.example'));
        $this->assertTrue(VoipWebhookGuard::validList("192.0.2.50\n2001:db8::/64"));
    }

    public function test_one_digit_extension_is_accepted_and_injection_rejected(): void
    {
        $this->assertStringContainsString("SetExten ('1')",SmartCommands::routeTo('1')['commands']);
        $this->expectException(\InvalidArgumentException::class);
        SmartCommands::routeTo("1'); System('bad');");
    }

    public function test_line_url_is_tokenless_but_unlisted_ip_is_forbidden(): void
    {
        $centre=Centre::query()->first();
        if(!$centre) $this->markTestSkipped('Create a test centre in normal seed fixture');
        $lineId=DB::table('voip_lines')->insertGetId([
            'centre_id'=>$centre->id,'title'=>'خط آزمون','did'=>'+982199998877',
            'scenario'=>'appointment_5','allowed_ips'=>'203.0.113.10','enabled'=>true,
            'created_at'=>now(),'updated_at'=>now(),
        ]);
        $url='/api/voip/lines/'.$lineId.'/smart-api';
        $this->assertStringNotContainsString('token',$url);
        $this->withServerVariables(['REMOTE_ADDR'=>'198.51.100.2'])
            ->post($url,['src'=>'09123456789','unique_id'=>'sample-call'])->assertForbidden();
        $this->assertSame('ip_denied',DB::table('voip_webhook_logs')->where('line_id',$lineId)->value('result'));
    }

    public function test_default_shifts_can_be_created_for_new_centres(): void
    {
        $centreId=DB::table('centres')->insertGetId(['name'=>'مرکز نمونه ویپ','code'=>'VOIP-TST-46',
            'is_active'=>true,'created_at'=>now(),'updated_at'=>now()]);
        app(\App\Http\Controllers\Voip\VoipCentreController::class)->ensure($centreId);
        $times=DB::table('voip_shift_schedules')->where('centre_id',$centreId)->orderBy('starts_at')->pluck('starts_at')->all();
        $this->assertCount(2,$times);
        $this->assertSame(['06:00:00','14:00:00'],array_map(fn($x)=>substr($x,0,8),$times));
        $this->assertNotNull(app(ShiftRoster::class)->activeShift($centreId));
    }
}
