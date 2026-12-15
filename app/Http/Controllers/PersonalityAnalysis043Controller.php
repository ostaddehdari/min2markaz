<?php
namespace App\Http\Controllers;
use App\Models\Client;
use App\Services\PersonalityAnalysis043;
use Illuminate\Http\Request;
class PersonalityAnalysis043Controller {
 public function show(Request $request,Client $client,PersonalityAnalysis043 $service){
  $actor=$request->user();abort_unless($actor->isSuperAdmin() || ((int)$actor->centre_id===(int)$client->centre_id && $actor->hasPermission('clients.view')),403);
  $report=$service->forClient($client);return view('reports.personality043',['client'=>$client,'report'=>$report]);
 }
}
