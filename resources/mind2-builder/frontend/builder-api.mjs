const csrf=()=>document.querySelector('meta[name=csrf-token]')?.content??'';
export async function request(base,path='',method='GET',body){
 const headers={Accept:'application/json','X-CSRF-TOKEN':csrf()};
 if(body!==undefined&&!(body instanceof FormData))headers['Content-Type']='application/json';
 const response=await fetch(base.replace(/\/$/,'')+path,{method,headers,credentials:'same-origin',body:body===undefined?undefined:body instanceof FormData?body:JSON.stringify(body),cache:'no-store'});
 if(!response.ok){let error;try{error=await response.json();}catch{}throw Error(error?.errors?.document?.[0]??error?.message??('خطا '+response.status));}
 return response.status===204?null:response.json();
}
