<?php
namespace App\Voip;

final class ScenarioTemplate
{
    public static function php(int $lineId): string
    {
        return <<<'SOURCE'
<?php
/**
 * Ensha 0.46.0 / Five shared SIP extensions / illustration of the SERVER code.
 * This draft is informational and is NOT eval()'ed, included, or executed from the admin panel.
 * The production implementation is in app/Http/Controllers/Voip/SmartApiController.php
 * and app/Voip/{AppointmentResolver,VoipHub,SmartCommands}.php.
 * For a live Simotel dialplan wire exit(connect) to the 30s dial component,
 * and exit(end) to hangup. Verified outcome events go to the line Event URL.
 */
function enshaRouteIncoming(int $lineId, string $src, string $callId): array {
    $line = \Illuminate\Support\Facades\DB::table('voip_lines')->find($lineId);
    if (!$line || !$line->enabled) return \App\Voip\SmartCommands::playAndExit('ensha-error');
    $matched = app(\App\Voip\AppointmentResolver::class)->match($line->centre_id, $src);
    if ($matched['state'] === 'not_yet') return \App\Voip\SmartCommands::playAndExit('ensha-not-yet');
    if ($matched['state'] !== 'valid') return \App\Voip\SmartCommands::playAndExit('ensha-no-appointment');
    // VoipHub only leases one of the first FIVE enabled extensions (shared pool).
    // A device must report successful SIP registration before this step.
    $ext = app(\App\Voip\VoipHub::class)->claimForCall(
        $line->centre_id, $matched['appointment'], $callId, $src, $line->id
    );
    return $ext
        ? \App\Voip\SmartCommands::routeTo($ext)
        : \App\Voip\SmartCommands::playAndExit('ensha-unavailable');
}
// Busy / no-answer / caller-abandoned depend on VERIFIED PBX events, not caller input.
SOURCE;
    }
}
