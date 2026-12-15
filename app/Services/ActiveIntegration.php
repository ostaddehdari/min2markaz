<?php
namespace App\Services;
use App\Models\{CentreIntegration,GlobalIntegration,CentreSmsAccount};
class ActiveIntegration {
    public function selected(int $centreId,string $category): CentreIntegration|GlobalIntegration|CentreSmsAccount|null {
        if(\App\Models\Centre::whereKey($centreId)->where('is_demo',true)->exists()) return null;
        if($category==='sms'){
            $local=CentreSmsAccount::where('centre_id',$centreId)->where('is_active',true)->where('is_service_default',true)->first();
            if($local)return $local;
            // A legacy global service may still be shared; centre credentials are managed only in accounts.
            return GlobalIntegration::where('is_active',true)->whereIn('driver',array_keys(IntegrationCatalog::group('sms')))->first();
        }
        $allowed=array_keys(IntegrationCatalog::group($category));
        $local=CentreIntegration::where('centre_id',$centreId)->where('is_active',true)->whereIn('driver',$allowed)->first();
        if($local) return $local;
        return GlobalIntegration::where('is_active',true)->whereIn('driver',$allowed)->first();
    }
    public function selectedNumber(int $centreId): ?object {
        if(\App\Models\Centre::whereKey($centreId)->where('is_demo',true)->exists()) return null;
        $local=\Illuminate\Support\Facades\DB::table('integration_virtual_numbers')->where('centre_id',$centreId)->where('is_active',true)->first();
        return $local ?: \Illuminate\Support\Facades\DB::table('integration_virtual_numbers')->whereNull('centre_id')->where('is_global',true)->where('is_active',true)->first();
    }
    public function forDriver(int $centreId,string $driver): CentreIntegration|GlobalIntegration|null {
        if(\App\Models\Centre::whereKey($centreId)->where('is_demo',true)->exists()) return null;
        $local=CentreIntegration::where('centre_id',$centreId)->where('driver',$driver)->where('is_active',true)->first();
        if($local)return $local;
        // Local selection always takes precedence over a globally shared provider.
        $cat=IntegrationCatalog::get($driver)['category']??null;
        if($cat && CentreIntegration::where('centre_id',$centreId)->where('is_active',true)->whereIn('driver',array_keys(IntegrationCatalog::group($cat)))->exists())return null;
        return GlobalIntegration::where('driver',$driver)->where('is_active',true)->first();
    }
}
