import {test} from 'node:test';
import assert from 'node:assert/strict';
import {getJson,siteState} from '../../resources/mind2-builder/frontend/api.mjs';
test('API uses same-origin credentials and no-store without authorization token',async()=>{
 const data=await getJson('http://localhost/api',{fetcher:async(url,options)=>{assert.equal(options.credentials,'same-origin');assert.equal(options.cache,'no-store');assert.deepEqual(options.headers,{Accept:'application/json'});return {ok:true,json:async()=>({success:true})};}});
 assert.deepEqual(data,{success:true});
});
test('errors retain HTTP status but not server body',async()=>{
 await assert.rejects(()=>getJson('http://localhost/api',{fetcher:async()=>({ok:false,status:403})}),{status:403});
 assert.deepEqual(siteState({error:{status:403,details:'private'}}).error,{status:403,message:'ارتباط با مرکز برقرار نشد.'});
});
test('browser API rejects cross-origin request before calling fetch',async()=>{
 globalThis.location={href:'https://centre.example/sites/one',origin:'https://centre.example'};
 try{await assert.rejects(()=>getJson('https://other.example/api',{fetcher:async()=>{throw Error('unexpected')}}),/Cross-origin/);}finally{delete globalThis.location;}
});
