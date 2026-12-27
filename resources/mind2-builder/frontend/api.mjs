export async function getJson(url,{signal,fetcher=globalThis.fetch}={}) {
  const target=new URL(url,globalThis.location?.href??'http://localhost');
  if(globalThis.location && target.origin!==globalThis.location.origin) throw new Error('Cross-origin browser API forbidden');
  const c=new AbortController();const stop=()=>c.abort();if(signal?.aborted)stop();else signal?.addEventListener('abort',stop,{once:true});const timer=setTimeout(stop,15000);let response;try{response=await fetcher(target.href,{headers:{Accept:'application/json'},credentials:'same-origin',signal:c.signal,cache:'no-store'});return await parse(response);}catch(e){if(c.signal.aborted&&!signal?.aborted)throw new Error('API timeout');throw e;}finally{clearTimeout(timer);signal?.removeEventListener('abort',stop);}
}
async function parse(response){
  if(!response.ok){const error=new Error('API request failed');error.status=response.status;throw error;}
  return response.json();
}
export function siteState({loading=false,data=null,error=null}={}) {
  return {loading:Boolean(loading),data,error:error?{status:error.status??0,message:'ارتباط با مرکز برقرار نشد.'}:null};
}
