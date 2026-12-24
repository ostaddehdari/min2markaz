export async function getJson(url,{signal,fetcher=globalThis.fetch}={}) {
  const target=new URL(url,globalThis.location?.href??'http://localhost');
  if(globalThis.location && target.origin!==globalThis.location.origin) throw new Error('Cross-origin browser API forbidden');
  const response=await fetcher(target.href,{headers:{Accept:'application/json'},credentials:'same-origin',signal,cache:'no-store'});
  if(!response.ok){const error=new Error('API request failed');error.status=response.status;throw error;}
  return response.json();
}
export function siteState({loading=false,data=null,error=null}={}) {
  return {loading:Boolean(loading),data,error:error?{status:error.status??0,message:'ارتباط با مرکز برقرار نشد.'}:null};
}
